<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ProcessRunner;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Static review of the cloned repo. Two layers:
 *   1. PHPStan (level 5) — real type/logic errors, if the binary is present.
 *   2. Heuristics for "AI slop" and security anti-patterns that static
 *      analysers miss: debug leftovers, string-interpolated SQL (rule 4),
 *      disabled TLS verification, hardcoded debug, raw AI comments, god-files.
 */
class CodeQualityScanner implements ScannerModule
{
    private const SCAN_EXT = ['php', 'js', 'ts', 'vue', 'blade.php'];

    private const SKIP_DIRS = ['vendor', 'node_modules', '.git', 'storage', 'public/build', 'dist'];

    /** pattern => [severity, title, remediation, ref] */
    private const PATTERNS = [
        '/\b(dd|dump|var_dump|print_r|ray)\s*\(/i' => [
            'low', 'Debug statement left in code',
            'Remove dd()/dump()/var_dump() before shipping; they leak data and halt execution.',
            'CWE-489',
        ],
        '/console\.(log|debug)\s*\(/i' => [
            'info', 'console.log left in front-end code',
            'Strip console logging from production bundles.',
            null,
        ],
        '/(whereRaw|orWhereRaw|havingRaw|DB::raw|selectRaw)\s*\(\s*["\'][^"\']*\$\{?\w+/i' => [
            'high', 'Possible SQL injection: variable interpolated into raw SQL',
            'Never concatenate input into SQL. Use bindings: ->whereRaw("col = ?", [$value]) (rule 4).',
            'CWE-89',
        ],
        '/[\'"]verify[\'"]\s*=>\s*false/i' => [
            'high', 'TLS verification disabled in an HTTP client',
            'Never disable certificate verification in production; it enables man-in-the-middle attacks.',
            'CWE-295',
        ],
        '/CURLOPT_SSL_VERIFYPEER\s*,\s*(false|0)/i' => [
            'high', 'cURL certificate verification disabled',
            'Set CURLOPT_SSL_VERIFYPEER to true and provide a CA bundle.',
            'CWE-295',
        ],
        '/\beval\s*\(/i' => [
            'high', 'Use of eval()',
            'Remove eval(); it is a frequent RCE vector. Refactor to explicit logic.',
            'CWE-95',
        ],
        '/\bmd5\s*\(|\bsha1\s*\(/i' => [
            'low', 'Weak hash (md5/sha1) in code',
            'Use password_hash()/Hash::make() (Argon2id) for secrets; SHA-256+ for integrity (rule 1).',
            'CWE-327',
        ],
        '/APP_DEBUG\s*=\s*true/i' => [
            'medium', 'APP_DEBUG=true committed',
            'Ensure production runs with APP_DEBUG=false; never commit it as true.',
            'CWE-489',
        ],
        '/\b(as an ai language model|here is the (updated|complete|full) (code|file)|i cannot|i apologize, but)/i' => [
            'medium', 'Raw AI output left in source',
            'Remove the assistant preamble/refusal text that was pasted into the file.',
            null,
        ],
        '/\/\/\s*(TODO|FIXME|HACK|XXX)\b/i' => [
            'info', 'TODO/FIXME/HACK marker',
            'Resolve or ticket the marker; clusters of these signal unfinished work.',
            null,
        ],
    ];

    public function __construct(private readonly ProcessRunner $runner) {}

    public function slug(): string
    {
        return 'code_quality';
    }

    public function supports(ScanContext $context): bool
    {
        return ! empty($context->target->repo_url)
            && $this->runner->binaryExists(config('negahban.bin.git'));
    }

    public function run(ScanContext $context): array
    {
        $repoDir = $this->ensureClone($context);
        if ($repoDir === null) {
            return [new FindingData(
                module: $this->slug(),
                severity: Severity::Info,
                title: 'Repository could not be cloned',
                remediation: 'Check repo_url, the branch and read access from the scanner host.',
                location: $context->target->repo_url,
            )];
        }

        $findings = array_merge(
            $this->heuristics($repoDir),
            $this->phpstan($context, $repoDir),
        );

        return $findings;
    }

    /** Walk source files once and apply every regex. */
    private function heuristics(string $repoDir): array
    {
        $findings = [];
        $todoCount = 0;

        $iter = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($repoDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iter as $file) {
            /** @var SplFileInfo $file */
            if (! $file->isFile()) {
                continue;
            }
            $path = $file->getPathname();
            $rel = ltrim(str_replace($repoDir, '', $path), '/');

            if ($this->skip($rel) || ! $this->scannable($file->getFilename())) {
                continue;
            }

            // God-file heuristic.
            $lines = @file($path) ?: [];
            if (count($lines) > 800 && str_ends_with($file->getFilename(), '.php')) {
                $findings[] = new FindingData(
                    module: $this->slug(),
                    severity: Severity::Low,
                    title: 'Very large file ('.count($lines).' lines)',
                    description: 'Oversized files are a maintainability smell and often a sign of copy-paste/AI bloat.',
                    remediation: 'Split responsibilities into smaller classes/components.',
                    location: $rel,
                );
            }

            foreach ($lines as $n => $line) {
                foreach (self::PATTERNS as $pattern => [$sev, $title, $fix, $ref]) {
                    if (preg_match($pattern, $line)) {
                        if (str_contains($title, 'TODO')) {
                            $todoCount++;
                            continue; // aggregated below, not one-per-line
                        }
                        $findings[] = new FindingData(
                            module: $this->slug(),
                            severity: Severity::fromLabel($sev),
                            title: $title,
                            evidence: $rel.':'.($n + 1).'  '.trim(mb_substr($line, 0, 200)),
                            remediation: $fix,
                            location: $rel.':'.($n + 1),
                            reference: $ref,
                        );
                    }
                }
            }
        }

        if ($todoCount > 0) {
            $findings[] = new FindingData(
                module: $this->slug(),
                severity: $todoCount > 40 ? Severity::Low : Severity::Info,
                title: "{$todoCount} TODO/FIXME/HACK markers across the codebase",
                remediation: 'Triage the backlog of in-code markers; large counts indicate unfinished features.',
                location: 'repository',
            );
        }

        return $findings;
    }

    /** Run PHPStan if present and a Laravel/PHP project is detected. */
    private function phpstan(ScanContext $context, string $repoDir): array
    {
        if (! is_file($repoDir.'/composer.json')
            || ! $this->runner->binaryExists(config('negahban.bin.phpstan'))) {
            return [];
        }

        $paths = array_values(array_filter(
            ['app', 'src', 'routes'],
            fn ($d) => is_dir($repoDir.'/'.$d)
        ));
        if (! $paths) {
            return [];
        }

        $result = $this->runner->run(array_merge([
            config('negahban.bin.phpstan'), 'analyse',
            '--level', '5',
            '--error-format', 'json',
            '--no-progress', '--memory-limit', '1G',
        ], $paths), $repoDir, 600);

        $json = json_decode($result['stdout'], true);
        if (! is_array($json) || ! isset($json['files'])) {
            return [];
        }

        $findings = [];
        $count = 0;
        foreach ($json['files'] as $path => $data) {
            foreach ($data['messages'] ?? [] as $msg) {
                if ($count++ >= 100) {  // cap noise; totals still in evidence
                    break 2;
                }
                $rel = ltrim(str_replace($repoDir, '', $path), '/');
                $findings[] = new FindingData(
                    module: $this->slug(),
                    severity: Severity::Low,
                    title: 'PHPStan: '.mb_substr($msg['message'], 0, 120),
                    evidence: $rel.':'.($msg['line'] ?? '?'),
                    remediation: 'Fix the static-analysis error; these are real type/logic bugs.',
                    location: $rel.':'.($msg['line'] ?? ''),
                );
            }
        }

        $total = $json['totals']['file_errors'] ?? 0;
        if ($total > 0) {
            array_unshift($findings, new FindingData(
                module: $this->slug(),
                severity: $total > 200 ? Severity::Medium : Severity::Low,
                title: "PHPStan reported {$total} errors at level 5",
                remediation: 'Work the error list down; adopt PHPStan in CI so new slop cannot merge (rule 11).',
                location: 'repository',
            ));
        }

        return $findings;
    }

    private function ensureClone(ScanContext $context): ?string
    {
        $dir = $context->workdir.'/repo';
        if (is_dir($dir.'/.git')) {
            return $dir;
        }
        $result = $this->runner->run([
            config('negahban.bin.git'), 'clone', '--depth', '200',
            '--branch', $context->target->repo_ref ?: 'main', '--single-branch',
            $context->target->repo_url, $dir,
        ], timeout: 300);

        return $result['exit'] === 0 && is_dir($dir) ? $dir : null;
    }

    private function skip(string $rel): bool
    {
        foreach (self::SKIP_DIRS as $d) {
            if (str_starts_with($rel, $d.'/') || str_contains($rel, '/'.$d.'/')) {
                return true;
            }
        }

        return false;
    }

    private function scannable(string $filename): bool
    {
        foreach (self::SCAN_EXT as $ext) {
            if (str_ends_with($filename, '.'.$ext)) {
                return true;
            }
        }

        return false;
    }
}
