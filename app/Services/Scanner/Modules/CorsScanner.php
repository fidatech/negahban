<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Probes for a permissive CORS policy by sending a crafted Origin header and
 * seeing whether the site reflects it back with credentials allowed. That
 * combination lets any website read authenticated responses from this one.
 * A single GET — non-destructive.
 */
class CorsScanner implements ScannerModule
{
    public function slug(): string
    {
        return 'cors';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $evil = 'https://negahban-cors-probe.example';
        $client = new Client([
            'timeout'         => config('negahban.http_timeout', 15),
            'http_errors'     => false,
            'allow_redirects' => false,
            'headers'         => [
                'User-Agent' => 'Negahban/1.0 (+security-audit; authorized)',
                'Origin'     => $evil,
            ],
        ]);

        try {
            $res = $client->get($context->url());
        } catch (GuzzleException) {
            return [];
        }

        $acao = $res->getHeaderLine('Access-Control-Allow-Origin');
        $acac = strtolower($res->getHeaderLine('Access-Control-Allow-Credentials'));

        $findings = [];

        $reflectsEvil = $acao === $evil;
        $wildcard     = $acao === '*';

        if ($reflectsEvil && $acac === 'true') {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::High,
                title: 'CORS reflects any origin with credentials',
                description: 'The site echoes an arbitrary Origin and allows credentials, so any website can read authenticated responses from it.',
                evidence: "Sent Origin: {$evil}\nAccess-Control-Allow-Origin: {$acao}\nAccess-Control-Allow-Credentials: {$acac}",
                remediation: 'Never reflect the Origin blindly. Allow only a fixed allow-list of trusted origins, and only send Allow-Credentials for those.',
                location: $context->url(), reference: 'CWE-942',
            );
        } elseif ($wildcard && $acac === 'true') {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Medium,
                title: 'CORS wildcard with credentials',
                description: 'Access-Control-Allow-Origin is * together with credentials — browsers block this, but it signals a misconfigured CORS policy.',
                evidence: "Access-Control-Allow-Origin: *\nAccess-Control-Allow-Credentials: true",
                remediation: 'Replace the wildcard with an explicit allow-list of trusted origins.',
                location: $context->url(), reference: 'CWE-942',
            );
        } elseif ($reflectsEvil) {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Low,
                title: 'CORS reflects arbitrary origin',
                description: 'The site echoes any Origin it receives. Without credentials the impact is limited, but it is still an over-permissive policy.',
                evidence: "Sent Origin: {$evil}\nAccess-Control-Allow-Origin: {$acao}",
                remediation: 'Return Access-Control-Allow-Origin only for origins on a trusted allow-list.',
                location: $context->url(), reference: 'CWE-942',
            );
        }

        return $findings;
    }
}
