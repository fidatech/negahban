<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ProcessRunner;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;

/**
 * Wraps testssl.sh (https://testssl.sh). Runs a read-only TLS assessment and
 * normalises its JSON into findings: weak protocols, bad ciphers, expiring or
 * invalid certificates, and known TLS vulns (Heartbleed, ROBOT, etc.).
 */
class TlsScanner implements ScannerModule
{
    public function __construct(private readonly ProcessRunner $runner) {}

    public function slug(): string
    {
        return 'tls';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'https://')
            && $this->runner->binaryExists(config('negahban.bin.testssl'));
    }

    public function run(ScanContext $context): array
    {
        $out = $context->moduleDir($this->slug()).'/testssl.json';

        $result = $this->runner->run([
            config('negahban.bin.testssl'),
            '--quiet',
            '--jsonfile', $out,
            '--severity', 'LOW',     // only report LOW and above
            '--protocols', '--server-defaults', '--vulnerable', '--headers',
            $context->host(),
        ]);

        if (! is_file($out)) {
            return [$this->toolError($context, $result)];
        }

        $rows = json_decode((string) file_get_contents($out), true) ?: [];
        $findings = [];

        foreach ($rows as $row) {
            $sev = strtoupper($row['severity'] ?? 'INFO');
            if (in_array($sev, ['OK', 'INFO', 'DEBUG', 'WARN'], true)) {
                continue;
            }

            $findings[] = new FindingData(
                module: $this->slug(),
                severity: $this->mapSeverity($sev),
                title: 'TLS: '.($row['id'] ?? 'issue'),
                description: $row['finding'] ?? null,
                evidence: isset($row['finding']) ? "{$row['id']}: {$row['finding']}" : null,
                remediation: 'Harden the TLS config: disable TLS < 1.2, drop weak ciphers, renew/repair the certificate, and patch the named vulnerability.',
                location: $context->host(),
                reference: $this->cweFor($row['id'] ?? ''),
            );
        }

        return $findings;
    }

    private function mapSeverity(string $s): Severity
    {
        return match ($s) {
            'CRITICAL' => Severity::Critical,
            'HIGH'     => Severity::High,
            'MEDIUM'   => Severity::Medium,
            default    => Severity::Low,
        };
    }

    private function cweFor(string $id): ?string
    {
        return match (true) {
            str_contains($id, 'cert')    => 'CWE-295',
            str_contains($id, 'cipher')  => 'CWE-327',
            str_contains($id, 'heartbleed'), str_contains($id, 'robot'), str_contains($id, 'BREACH') => 'CWE-310',
            default => null,
        };
    }

    private function toolError(ScanContext $context, array $result): FindingData
    {
        return new FindingData(
            module: $this->slug(),
            severity: Severity::Info,
            title: 'TLS scan did not complete',
            description: 'testssl.sh produced no JSON output.',
            evidence: $result['timedOut'] ? $result['stderr'] : mb_substr($result['stderr'] ?: $result['stdout'], 0, 1000),
            remediation: 'Confirm testssl.sh is installed and the host is reachable on 443.',
            location: $context->host(),
        );
    }
}
