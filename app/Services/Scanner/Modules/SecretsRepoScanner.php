<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ProcessRunner;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;

/**
 * Clones the target's repository and runs gitleaks over its full history to
 * find committed secrets (API keys, tokens, private keys, DB creds) — the
 * most damaging and most common AI-assisted mistake (rule 2). The clone is
 * reused by CodeQualityScanner within the same scan.
 */
class SecretsRepoScanner implements ScannerModule
{
    public function __construct(private readonly ProcessRunner $runner) {}

    public function slug(): string
    {
        return 'secrets_repo';
    }

    public function supports(ScanContext $context): bool
    {
        return ! empty($context->target->repo_url)
            && $this->runner->binaryExists(config('negahban.bin.gitleaks'))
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
                description: 'Secret scanning was skipped because the repo clone failed.',
                remediation: 'Check repo_url, the branch, and that the scanner host has read access (deploy key).',
                location: $context->target->repo_url,
            )];
        }

        $report = $context->moduleDir($this->slug()).'/gitleaks.json';
        $result = $this->runner->run([
            config('negahban.bin.gitleaks'),
            'detect',
            '--source', $repoDir,
            '--report-format', 'json',
            '--report-path', $report,
            '--redact',            // never write the raw secret to our DB
            '--exit-code', '0',
        ], $repoDir);

        if (! is_file($report)) {
            return [new FindingData(
                module: $this->slug(),
                severity: Severity::Info,
                title: 'gitleaks did not produce a report',
                evidence: mb_substr($result['stderr'], 0, 800),
                location: $context->target->repo_url,
            )];
        }

        $leaks = json_decode((string) file_get_contents($report), true) ?: [];
        $findings = [];
        $seen = [];

        foreach ($leaks as $leak) {
            // Dedupe by rule+file — history often repeats the same leak.
            $k = ($leak['RuleID'] ?? '').'|'.($leak['File'] ?? '');
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;

            $findings[] = new FindingData(
                module: $this->slug(),
                severity: Severity::High,
                title: 'Committed secret: '.($leak['Description'] ?? $leak['RuleID'] ?? 'secret'),
                description: 'A credential-shaped string was found in the repository history.',
                evidence: trim(
                    'file: '.($leak['File'] ?? '?').':'.($leak['StartLine'] ?? '?')."\n".
                    'commit: '.mb_substr($leak['Commit'] ?? '', 0, 12)."\n".
                    'match: '.($leak['Secret'] ?? '[redacted]') // already redacted by gitleaks
                ),
                remediation: 'Rotate the secret NOW (assume it is burned), remove it from history (git filter-repo/BFG), and load it from env going forward (rule 2).',
                location: ($leak['File'] ?? '').':'.($leak['StartLine'] ?? ''),
                reference: 'CWE-798',
            );
        }

        return $findings;
    }

    /**
     * Clone (or reuse) the repo into the scan workspace. Shared with the code
     * quality module via a deterministic path under the scan workdir.
     */
    private function ensureClone(ScanContext $context): ?string
    {
        $dir = $context->workdir.'/repo';
        if (is_dir($dir.'/.git')) {
            return $dir; // already cloned earlier in this scan
        }

        $result = $this->runner->run([
            config('negahban.bin.git'), 'clone',
            '--depth', '200',
            '--branch', $context->target->repo_ref ?: 'main',
            '--single-branch',
            $context->target->repo_url,
            $dir,
        ], timeout: 300);

        return $result['exit'] === 0 && is_dir($dir) ? $dir : null;
    }
}
