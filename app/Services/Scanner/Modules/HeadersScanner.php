<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Native HTTP probe: inspects response headers and Set-Cookie flags for the
 * defensive controls every production site should carry (rules 6, and OWASP
 * Secure Headers). No external tooling required.
 */
class HeadersScanner implements ScannerModule
{
    private const EXPECTED = [
        'strict-transport-security' => [
            'sev'   => 'high',
            'title' => 'Missing HSTS (Strict-Transport-Security)',
            'fix'   => 'Send Strict-Transport-Security: max-age=31536000; includeSubDomains on all HTTPS responses.',
            'ref'   => 'https://owasp.org/www-project-secure-headers/#http-strict-transport-security',
        ],
        'content-security-policy' => [
            'sev'   => 'medium',
            'title' => 'Missing Content-Security-Policy',
            'fix'   => 'Define a CSP that restricts script/style/connect sources to trusted origins.',
            'ref'   => 'https://owasp.org/www-project-secure-headers/#content-security-policy',
        ],
        'x-content-type-options' => [
            'sev'   => 'low',
            'title' => 'Missing X-Content-Type-Options: nosniff',
            'fix'   => 'Send X-Content-Type-Options: nosniff to stop MIME sniffing.',
            'ref'   => 'CWE-693',
        ],
        'x-frame-options' => [
            'sev'   => 'medium',
            'title' => 'Missing clickjacking protection',
            'fix'   => 'Send X-Frame-Options: DENY (or a frame-ancestors CSP directive).',
            'ref'   => 'CWE-1021',
        ],
        'referrer-policy' => [
            'sev'   => 'low',
            'title' => 'Missing Referrer-Policy',
            'fix'   => 'Send Referrer-Policy: strict-origin-when-cross-origin.',
            'ref'   => 'https://owasp.org/www-project-secure-headers/',
        ],
    ];

    public function slug(): string
    {
        return 'headers';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $findings = [];

        try {
            $client = new Client([
                'timeout'         => config('negahban.http_timeout', 15),
                'http_errors'     => false,
                'allow_redirects' => ['max' => 5],
                'headers'         => ['User-Agent' => 'Negahban/1.0 (+security-audit; authorized)'],
            ]);
            $response = $client->get($context->url());
        } catch (GuzzleException $e) {
            return [new FindingData(
                module: $this->slug(),
                severity: Severity::Medium,
                title: 'Site unreachable during header scan',
                description: 'Negahban could not fetch the homepage to inspect headers.',
                evidence: $e->getMessage(),
                remediation: 'Confirm the URL is correct and reachable from the scanner host.',
                location: $context->url(),
            )];
        }

        // Normalise header names to lowercase once.
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', $values);
        }

        // --- Missing defensive headers ------------------------------------
        foreach (self::EXPECTED as $header => $meta) {
            if (! array_key_exists($header, $headers)) {
                $findings[] = new FindingData(
                    module: $this->slug(),
                    severity: Severity::fromLabel($meta['sev']),
                    title: $meta['title'],
                    description: "The response did not include the {$header} header.",
                    remediation: $meta['fix'],
                    location: $context->url(),
                    reference: $meta['ref'],
                );
            }
        }

        // --- Server/tech banner leakage -----------------------------------
        foreach (['server', 'x-powered-by', 'x-aspnet-version'] as $leaky) {
            if (! empty($headers[$leaky]) && preg_match('/[\d.]/', $headers[$leaky])) {
                $findings[] = new FindingData(
                    module: $this->slug(),
                    severity: Severity::Low,
                    title: 'Version banner disclosed in '.$leaky,
                    description: 'The server advertises software versions that help an attacker match known exploits.',
                    evidence: "{$leaky}: {$headers[$leaky]}",
                    remediation: 'Strip or obfuscate version strings (e.g. expose_php=Off, ServerTokens Prod).',
                    location: $context->url(),
                    reference: 'CWE-200',
                );
            }
        }

        // --- Cookie flags (rule 6) ----------------------------------------
        foreach ($response->getHeader('Set-Cookie') as $cookie) {
            $name = trim(explode('=', $cookie, 2)[0]);
            $lc = strtolower($cookie);
            $missing = [];
            if (! str_contains($lc, 'secure'))    { $missing[] = 'Secure'; }
            if (! str_contains($lc, 'httponly'))  { $missing[] = 'HttpOnly'; }
            if (! str_contains($lc, 'samesite'))  { $missing[] = 'SameSite'; }

            if ($missing) {
                $findings[] = new FindingData(
                    module: $this->slug(),
                    severity: in_array('Secure', $missing, true) || in_array('HttpOnly', $missing, true)
                        ? Severity::Medium : Severity::Low,
                    title: "Cookie '{$name}' missing flags: ".implode(', ', $missing),
                    description: 'Session-bearing cookies without these flags are exposed to theft over HTTP or via JavaScript.',
                    evidence: mb_substr($cookie, 0, 300),
                    remediation: 'Set Secure, HttpOnly and SameSite on every cookie that carries auth/session state.',
                    location: $context->url(),
                    reference: 'CWE-614',
                );
            }
        }

        return $findings;
    }
}
