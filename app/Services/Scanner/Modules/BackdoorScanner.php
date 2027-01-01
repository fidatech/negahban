<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\ResponseInterface;

/**
 * Looks for signs that a site has *already been compromised*: known web-shell
 * and backdoor filenames (config('negahban.backdoor_paths')) and the response
 * fingerprints they tend to carry (config('negahban.backdoor_markers')).
 *
 * This is pure detection. Negahban issues a single GET per path and never
 * sends a command, uploads anything, or interacts with a shell it finds — it
 * only tells the owner "this looks planted, go remove it". Non-intrusive, so
 * it runs for every account against its own sites.
 */
class BackdoorScanner implements ScannerModule
{
    public function slug(): string
    {
        return 'backdoor';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $paths   = (array) config('negahban.backdoor_paths', []);
        $markers = (array) config('negahban.backdoor_markers', []);
        $base    = $context->url().'/';

        $client = new Client([
            'timeout'         => config('negahban.http_timeout', 15),
            'http_errors'     => false,
            'allow_redirects' => false,
            'headers'         => ['User-Agent' => 'Negahban/1.0 (+security-audit; authorized)'],
        ]);

        // Establish the soft-404 body length so sites that answer 200 for
        // everything don't produce a flood of false shells.
        $soft404 = $this->softNotFoundSignature($client, $base);

        $findings = [];
        $requests = function () use ($paths, $base) {
            foreach ($paths as $path) {
                yield $path => new Request('GET', $base.ltrim($path, '/'));
            }
        };

        $pool = new Pool($client, $requests(), [
            'concurrency' => 8,
            'fulfilled'   => function (ResponseInterface $res, $path) use (&$findings, $base, $soft404, $markers) {
                if ($res->getStatusCode() !== 200) {
                    return;
                }

                $body = (string) $res->getBody()->read(8192);

                // Ignore soft-404s (near-identical length to the not-found page).
                if ($soft404 !== null && abs(strlen($body) - $soft404) < 32) {
                    return;
                }

                $url = $base.ltrim($path, '/');
                $hit = $this->matchedMarker($body, $markers);

                if ($hit !== null) {
                    // A known shell fingerprint in the body — treat as live.
                    $findings[] = new FindingData(
                        module: $this->slug(),
                        severity: Severity::Critical,
                        title: "Active web shell detected: /{$path}",
                        description: 'A file at this path responds with the fingerprint of a known web shell/backdoor. The site is very likely compromised.',
                        evidence: "GET {$url} → 200\nmatched shell signature: \"{$hit}\"",
                        remediation: $this->remediation(),
                        location: $url,
                        reference: 'CWE-506',
                    );

                    return;
                }

                // A known shell *filename* that serves real (non-404) content,
                // but without a confirmed fingerprint. Flag for manual review.
                $findings[] = new FindingData(
                    module: $this->slug(),
                    severity: Severity::High,
                    title: "Suspicious file present: /{$path}",
                    description: 'This filename matches a common backdoor/upload-shell name and returns live content. Confirm it is a file you deployed on purpose.',
                    evidence: "GET {$url} → 200 (".strlen($body)." bytes)",
                    remediation: $this->remediation(),
                    location: $url,
                    reference: 'CWE-506',
                );
            },
            'rejected' => fn () => null,
        ]);

        $pool->promise()->wait();

        return $findings;
    }

    private function matchedMarker(string $body, array $markers): ?string
    {
        foreach ($markers as $marker) {
            if (stripos($body, $marker) !== false) {
                return $marker;
            }
        }

        return null;
    }

    private function softNotFoundSignature(Client $client, string $base): ?int
    {
        try {
            $probe = 'negahban-'.bin2hex(random_bytes(6)).'-404-check.php';
            $res = $client->get($base.$probe);
            if ($res->getStatusCode() === 200) {
                return strlen((string) $res->getBody()->read(8192));
            }
        } catch (GuzzleException) {
            // ignore
        }

        return null;
    }

    private function remediation(): string
    {
        return 'Take the site offline or into maintenance, then remove the file. '
            .'Assume full compromise: rotate all credentials and API keys, restore '
            .'application code from a known-clean source (not a backup that may also '
            .'be infected), review file timestamps and web-server logs for how it got '
            .'there, patch the entry point, and re-scan. Do not simply delete the file '
            .'and move on — attackers usually leave more than one way back in.';
    }
}
