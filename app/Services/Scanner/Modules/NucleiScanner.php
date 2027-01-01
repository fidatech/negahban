<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ProcessRunner;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;

/**
 * Wraps nuclei (https://github.com/projectdiscovery/nuclei), the community
 * templated scanner for known CVEs, default credentials, exposed panels and
 * misconfigurations. Runs in detection mode only: dos, fuzz and intrusive
 * (exploit) templates are always excluded, so it fingerprints and reports
 * weaknesses without attacking them — safe to offer on a shared instance.
 */
class NucleiScanner implements ScannerModule
{
    public function __construct(private readonly ProcessRunner $runner) {}

    public function slug(): string
    {
        return 'nuclei';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http')
            && $this->runner->binaryExists(config('negahban.bin.nuclei'));
    }

    public function run(ScanContext $context): array
    {
        $out = $context->moduleDir($this->slug()).'/nuclei.jsonl';

        $result = $this->runner->run([
            config('negahban.bin.nuclei'),
            '-target', $context->url(),
            '-jsonl', '-output', $out,
            '-severity', 'low,medium,high,critical',
            // Focus on high-signal detection categories so a scan finishes in
            // ~1-2 min instead of running the entire template library.
            '-tags', 'cve,exposure,misconfig,misconfiguration,default-login,exposed-panel,takeover,tech',
            '-rate-limit', '60',      // be gentle even on our own sites
            '-timeout', '8',
            '-concurrency', '40',
            '-no-color', '-silent',
            // Detection only: never run denial-of-service, fuzzing or
            // exploit/intrusive templates — we report weaknesses, never attack.
            '-exclude-tags', 'dos,fuzz,intrusive',
            // Server-hardening: don't phone home to update mid-scan and don't
            // use out-of-band interaction (interactsh), which a proxied box
            // usually can't reach and which otherwise makes nuclei error out.
            '-disable-update-check',
            '-no-interactsh',
        ], timeout: (int) config('negahban.nuclei_timeout', 180));
        // nuclei writes findings to -output incrementally, so even if we hit
        // the cap above we still parse whatever it found before stopping.

        if (! is_file($out)) {
            // nuclei exits 0 with no file when there are no hits — that's fine.
            if ($result['exit'] === 0) {
                return [];
            }

            return [new FindingData(
                module: $this->slug(),
                severity: Severity::Info,
                title: 'nuclei scan did not complete',
                evidence: $result['timedOut'] ? $result['stderr'] : mb_substr($result['stderr'], 0, 1000),
                remediation: 'Confirm nuclei is installed and templates are updated (nuclei -update-templates).',
                location: $context->url(),
            )];
        }

        $findings = [];
        foreach (explode("\n", trim((string) file_get_contents($out))) as $line) {
            if ($line === '') {
                continue;
            }
            $row = json_decode($line, true);
            if (! is_array($row)) {
                continue;
            }

            $info = $row['info'] ?? [];
            $findings[] = new FindingData(
                module: $this->slug(),
                severity: Severity::fromLabel($info['severity'] ?? 'info'),
                title: $info['name'] ?? ($row['template-id'] ?? 'nuclei finding'),
                description: $info['description'] ?? null,
                evidence: trim(($row['matched-at'] ?? '')."\n".($row['extracted-results'][0] ?? '')),
                remediation: $this->remediation($info),
                location: $row['matched-at'] ?? $context->url(),
                reference: $this->reference($info),
            );
        }

        return $findings;
    }

    private function remediation(array $info): string
    {
        $cves = $info['classification']['cve-id'] ?? [];
        if ($cves) {
            return 'Patch/upgrade the affected component to a version that fixes '
                .implode(', ', (array) $cves).'.';
        }

        return $info['remediation']
            ?? 'Review the matched template reference and restrict or patch the exposed component.';
    }

    private function reference(array $info): ?string
    {
        $cve = $info['classification']['cve-id'][0] ?? null;
        if ($cve) {
            return strtoupper($cve);
        }
        $ref = $info['reference'][0] ?? null;

        return $ref ? (string) $ref : null;
    }
}
