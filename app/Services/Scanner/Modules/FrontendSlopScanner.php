<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Bounded same-host crawl (up to 25 pages) that flags front-end "slop":
 *   - placeholder text (Lorem ipsum, "your text here", TODO markers)
 *   - leaked error pages / stack traces / DB errors
 *   - raw AI output accidentally shipped ("As an AI language model...")
 *   - broken internal links (4xx/5xx)
 *   - mixed-content assets on HTTPS pages
 */
class FrontendSlopScanner implements ScannerModule
{
    private const MAX_PAGES = 25;

    public function slug(): string
    {
        return 'frontend_slop';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $client = new Client([
            'timeout'         => config('negahban.http_timeout', 15),
            'http_errors'     => false,
            'allow_redirects' => ['max' => 3],
            'headers'         => ['User-Agent' => 'Negahban/1.0 (+security-audit; authorized)'],
        ]);

        $host = $context->host();
        $start = $context->url();
        $toVisit = [$start];
        $visited = [];
        $findings = [];
        $markers = config('negahban.slop_markers', []);
        $linkStatus = []; // url => code, cached across the crawl

        while ($toVisit && count($visited) < self::MAX_PAGES) {
            $page = array_shift($toVisit);
            if (isset($visited[$page])) {
                continue;
            }
            $visited[$page] = true;

            try {
                $res = $client->get($page);
            } catch (GuzzleException) {
                continue;
            }

            $code = $res->getStatusCode();
            $html = (string) $res->getBody();
            $lower = strtolower($html);

            // --- slop markers ---------------------------------------------
            foreach ($markers as $needle => $meta) {
                if (str_contains($lower, $needle)) {
                    $findings[] = new FindingData(
                        module: $this->slug(),
                        severity: Severity::fromLabel($meta['sev']),
                        title: $meta['label'],
                        description: "Matched the marker \"{$needle}\" in page output.",
                        evidence: $this->snippet($html, $needle),
                        remediation: $this->remediationFor($needle),
                        location: $page,
                    );
                }
            }

            // Only parse links on HTML responses.
            if (! str_contains(strtolower($res->getHeaderLine('Content-Type')), 'html')) {
                continue;
            }

            $crawler = new Crawler($html, $page);

            // --- mixed content on HTTPS -----------------------------------
            if (str_starts_with($page, 'https://')) {
                $insecure = $crawler->filter('img[src^="http://"], script[src^="http://"], link[href^="http://"]');
                if ($insecure->count() > 0) {
                    $findings[] = new FindingData(
                        module: $this->slug(),
                        severity: Severity::Low,
                        title: 'Mixed content on an HTTPS page',
                        description: "{$insecure->count()} asset(s) loaded over plain HTTP on a secure page.",
                        evidence: $insecure->first()->outerHtml(),
                        remediation: 'Load all assets over HTTPS (or protocol-relative) to avoid browser warnings and downgrade risk.',
                        location: $page,
                        reference: 'CWE-311',
                    );
                }
            }

            // --- collect links for broken-link check + crawl frontier -----
            $crawler->filter('a[href]')->each(function (Crawler $node) use (
                &$toVisit, &$linkStatus, $host, $client, &$findings, $page, $visited
            ) {
                $href = $node->attr('href');
                $abs = $this->absolutize($href, $page);
                if (! $abs) {
                    return;
                }

                $linkHost = parse_url($abs, PHP_URL_HOST);
                $sameHost = $linkHost === $host;

                // Extend the crawl frontier with same-host HTML pages.
                if ($sameHost && ! isset($visited[$abs]) && ! in_array($abs, $toVisit, true)
                    && ! preg_match('/\.(jpg|jpeg|png|gif|svg|webp|css|js|pdf|zip|ico|woff2?)$/i', $abs)) {
                    $toVisit[] = $abs;
                }

                // Check the link status once.
                if (! array_key_exists($abs, $linkStatus)) {
                    try {
                        $linkStatus[$abs] = $client->head($abs)->getStatusCode();
                    } catch (GuzzleException) {
                        $linkStatus[$abs] = 0;
                    }
                    if ($linkStatus[$abs] >= 400 || $linkStatus[$abs] === 0) {
                        $findings[] = new FindingData(
                            module: $this->slug(),
                            severity: $linkStatus[$abs] >= 500 ? Severity::Medium : Severity::Low,
                            title: 'Broken link ('.($linkStatus[$abs] ?: 'unreachable').')',
                            description: "A link points to a URL that returned {$linkStatus[$abs]}.",
                            evidence: "On {$page}\n→ {$abs}",
                            remediation: 'Fix or remove the link; broken links hurt UX and SEO.',
                            location: $abs,
                        );
                    }
                }
            });
        }

        return $this->dedupe($findings);
    }

    private function snippet(string $html, string $needle): string
    {
        $pos = stripos($html, $needle);
        $start = max(0, $pos - 60);

        return '…'.mb_substr(strip_tags(substr($html, $start, 220)), 0, 220).'…';
    }

    private function absolutize(string $href, string $base): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#')
            || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')
            || str_starts_with($href, 'javascript:')) {
            return null;
        }
        if (str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
            return $href;
        }
        $parts = parse_url($base);
        $scheme = $parts['scheme'] ?? 'https';
        // Preserve a non-default port — dropping it sends probes to :80/:443
        // and produces false "unreachable" results on staging/demo hosts.
        $authority = ($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (str_starts_with($href, '//')) {
            return $scheme.':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return "{$scheme}://{$authority}{$href}";
        }
        $path = rtrim(dirname($parts['path'] ?? '/'), '/');

        return "{$scheme}://{$authority}{$path}/{$href}";
    }

    /** One finding per (title, location). */
    private function dedupe(array $findings): array
    {
        $seen = [];
        $out = [];
        foreach ($findings as $f) {
            $key = $f->title.'|'.$f->location;
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $f;
            }
        }

        return $out;
    }

    private function remediationFor(string $needle): string
    {
        return match (true) {
            str_contains($needle, 'lorem') || str_contains($needle, 'dolor') || str_contains($needle, 'your text')
                => 'Replace placeholder copy with real content before launch.',
            str_contains($needle, 'stack') || str_contains($needle, 'whoops') || str_contains($needle, 'sqlstate') || str_contains($needle, 'undefined') || str_contains($needle, 'syntax error') || str_contains($needle, 'call to undefined')
                => 'Set APP_DEBUG=false in production and return a friendly error page; never leak traces (rule 8).',
            str_contains($needle, 'ai language model') || str_contains($needle, 'cannot assist') || str_contains($needle, 'here is the')
                => 'Remove raw AI output that was pasted into the page; review the surrounding content.',
            default => 'Remove this debug/placeholder marker from production output.',
        };
    }
}
