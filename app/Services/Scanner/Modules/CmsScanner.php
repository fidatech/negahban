<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Fingerprints the CMS (WordPress / Joomla / Drupal) and flags version
 * disclosure and exposed admin/config surfaces — the things an attacker looks
 * for first. Passive reads of the homepage plus a couple of well-known paths.
 */
class CmsScanner implements ScannerModule
{
    public function slug(): string
    {
        return 'cms';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $base = rtrim($context->url(), '/').'/';
        $client = new Client([
            'timeout'         => config('negahban.http_timeout', 15),
            'http_errors'     => false,
            'allow_redirects' => false,
            'headers'         => ['User-Agent' => 'Negahban/1.0 (+security-audit; authorized)'],
        ]);

        try {
            $home = (string) $client->get($base)->getBody();
        } catch (GuzzleException) {
            return [];
        }

        $findings = [];

        // Generator meta tag (WP/Joomla/Drupal all use it).
        if (preg_match('/<meta[^>]+name=["\']generator["\'][^>]+content=["\']([^"\']+)["\']/i', $home, $g)) {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Low,
                title: 'CMS version disclosed in generator tag',
                description: 'The page advertises its CMS and version, helping attackers match known exploits.',
                evidence: 'generator: '.$g[1],
                remediation: 'Remove the generator meta tag (WordPress: remove_action("wp_head","wp_generator")).',
                location: $base, reference: 'CWE-200',
            );
        }

        $isWp = stripos($home, '/wp-content/') !== false
            || stripos($home, '/wp-includes/') !== false
            || (isset($g[1]) && stripos($g[1], 'WordPress') !== false);

        if ($isWp) {
            // readme.html often leaks the exact WP version.
            try {
                $readme = $client->get($base.'readme.html');
                if ($readme->getStatusCode() === 200
                    && stripos((string) $readme->getBody()->read(2048), 'WordPress') !== false) {
                    $findings[] = new FindingData(
                        module: $this->slug(), severity: Severity::Medium,
                        title: 'WordPress readme.html exposed',
                        description: 'readme.html reveals the exact WordPress version.',
                        evidence: 'GET '.$base.'readme.html → 200 (WordPress)',
                        remediation: 'Delete or block readme.html, and keep WordPress core/plugins updated.',
                        location: $base.'readme.html', reference: 'CWE-200',
                    );
                }
            } catch (GuzzleException) {
                // ignore
            }

            // xmlrpc.php is a common brute-force / DDoS amplifier.
            try {
                $xmlrpc = $client->get($base.'xmlrpc.php');
                $body = (string) $xmlrpc->getBody()->read(512);
                if (in_array($xmlrpc->getStatusCode(), [200, 405], true) && stripos($body, 'XML-RPC') !== false) {
                    $findings[] = new FindingData(
                        module: $this->slug(), severity: Severity::Low,
                        title: 'WordPress xmlrpc.php is reachable',
                        description: 'xmlrpc.php is enabled and can be abused for credential brute-forcing and pingback DDoS.',
                        evidence: 'GET '.$base.'xmlrpc.php → '.$xmlrpc->getStatusCode(),
                        remediation: 'Disable XML-RPC if unused (block xmlrpc.php at the server or via a plugin).',
                        location: $base.'xmlrpc.php', reference: 'CWE-400',
                    );
                }
            } catch (GuzzleException) {
                // ignore
            }

            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Info,
                title: 'WordPress detected',
                description: 'The site runs WordPress. Keep core, themes and plugins patched and limit login attempts.',
                evidence: 'WordPress fingerprints present on homepage',
                remediation: 'Enable auto-updates, use strong admin passwords + 2FA, and a login rate-limiter.',
                location: $base, reference: null,
            );
        }

        return $findings;
    }
}
