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
 * Probes a wordlist of sensitive paths (config('negahban.sensitive_paths'))
 * with one GET each. A 200 carrying believable content is reported. This is
 * a non-destructive read — it only fetches what a browser could — and catches
 * the single most common AI-assisted mistake: secrets committed and served.
 */
class ExposedFilesScanner implements ScannerModule
{
    public function slug(): string
    {
        return 'exposed_files';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $paths = config('negahban.sensitive_paths', []);
        $base = $context->url().'/';

        $client = new Client([
            'timeout'         => config('negahban.http_timeout', 15),
            'http_errors'     => false,
            'allow_redirects' => false, // a redirect is not an exposure
            'headers'         => ['User-Agent' => 'Negahban/1.0 (+security-audit; authorized)'],
        ]);

        // First, establish how the site answers a path that cannot exist, so
        // we can ignore soft-404s (sites that return 200 for everything).
        $soft404 = $this->softNotFoundSignature($client, $base);

        $findings = [];
        $requests = function () use ($paths, $base) {
            foreach (array_keys($paths) as $path) {
                yield $path => new Request('GET', $base.ltrim($path, '/'));
            }
        };

        $pool = new Pool($client, $requests(), [
            'concurrency' => 8,
            'fulfilled'   => function (ResponseInterface $res, $path) use (&$findings, $paths, $base, $soft404) {
                if ($res->getStatusCode() !== 200) {
                    return;
                }

                $body = (string) $res->getBody()->read(4096);

                // Skip soft-404s: identical length/marker to the not-found page.
                if ($soft404 !== null && abs(strlen($body) - $soft404) < 32) {
                    return;
                }

                $meta = $paths[$path];
                // If a content needle is defined, require it to avoid false positives.
                if (! empty($meta['needle']) && stripos($body, $meta['needle']) === false) {
                    return;
                }

                $findings[] = new FindingData(
                    module: $this->slug(),
                    severity: Severity::fromLabel($meta['sev']),
                    title: "Sensitive path publicly accessible: /{$path}",
                    description: 'This path returned HTTP 200 and should never be reachable from the web.',
                    evidence: 'GET '.$base.ltrim($path, '/')." → 200 (".strlen($body)." bytes)\n"
                        .mb_substr(trim($body), 0, 300),
                    remediation: $this->remediationFor($path),
                    location: $base.ltrim($path, '/'),
                    reference: 'CWE-538',
                );
            },
            'rejected' => fn () => null, // network errors = not exposed
        ]);

        $pool->promise()->wait();

        return $findings;
    }

    private function softNotFoundSignature(Client $client, string $base): ?int
    {
        try {
            $probe = 'negahban-'.bin2hex(random_bytes(6)).'-404-check';
            $res = $client->get($base.$probe);
            if ($res->getStatusCode() === 200) {
                return strlen((string) $res->getBody()->read(4096));
            }
        } catch (GuzzleException) {
            // ignore
        }

        return null;
    }

    private function remediationFor(string $path): string
    {
        return match (true) {
            str_starts_with($path, '.env')     => 'Move secrets out of the web root; deny dotfiles at the server (location ~ /\. { deny all; }). Rotate any APP_KEY/DB creds that were exposed.',
            str_starts_with($path, '.git')     => 'Never deploy the .git directory. Deploy from CI artifacts and block /\.git at the web server.',
            str_contains($path, 'sql') || str_contains($path, 'backup')
                                               => 'Delete database dumps/backups from the web root immediately and store them off-server (rule 7).',
            str_contains($path, 'phpinfo') || str_contains($path, 'info.php')
                                               => 'Remove diagnostic scripts from production.',
            str_contains($path, 'telescope') || str_contains($path, 'ignition')
                                               => 'Disable debug tooling in production (APP_DEBUG=false, Telescope gated to admins).',
            default                            => 'Remove this file from the public web root or block it at the server.',
        };
    }
}
