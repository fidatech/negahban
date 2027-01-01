<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * On an HTTPS page, finds sub-resources (scripts, styles, images, iframes)
 * loaded over plain http://. Mixed content weakens the padlock: active mixed
 * content (scripts) can be tampered with in transit. One GET of the page.
 */
class MixedContentScanner implements ScannerModule
{
    public function slug(): string
    {
        return 'mixed_content';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'https://');
    }

    public function run(ScanContext $context): array
    {
        $client = new Client([
            'timeout'         => config('negahban.http_timeout', 15),
            'http_errors'     => false,
            'headers'         => ['User-Agent' => 'Negahban/1.0 (+security-audit; authorized)'],
        ]);

        try {
            $html = (string) $client->get($context->url())->getBody();
        } catch (GuzzleException) {
            return [];
        }

        // Collect http:// resources referenced by src/href, excluding anchors.
        preg_match_all('/\b(src|href)\s*=\s*["\'](http:\/\/[^"\']+)["\']/i', $html, $m, PREG_SET_ORDER);

        $active = [];   // scripts, iframes, objects — dangerous
        $passive = [];  // images, media — weaker
        foreach ($m as $hit) {
            $attr = strtolower($hit[1]);
            $url  = $hit[2];
            // Heuristic: src on script/iframe is active; treat href (stylesheets) as active too.
            if ($attr === 'src' || $attr === 'href') {
                // crude element sniff around the match
                if (preg_match('/<(script|iframe|object|embed)\b[^>]*'.preg_quote($url, '/').'/i', $html)
                    || preg_match('/rel=["\']stylesheet["\'][^>]*'.preg_quote($url, '/').'/i', $html)) {
                    $active[$url] = true;
                } else {
                    $passive[$url] = true;
                }
            }
        }

        $findings = [];
        if ($active) {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Medium,
                title: 'Active mixed content over HTTP',
                description: 'Scripts, stylesheets or iframes are loaded over http:// on an https:// page and can be modified in transit.',
                evidence: implode("\n", array_slice(array_keys($active), 0, 10)),
                remediation: 'Load every sub-resource over https:// (or protocol-relative), and add a Content-Security-Policy with upgrade-insecure-requests.',
                location: $context->url(), reference: 'CWE-311',
            );
        }
        if ($passive) {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Low,
                title: 'Passive mixed content over HTTP',
                description: 'Images or media are loaded over http:// on an https:// page.',
                evidence: implode("\n", array_slice(array_keys($passive), 0, 10)),
                remediation: 'Serve all media over https:// so the page is fully secure.',
                location: $context->url(), reference: 'CWE-311',
            );
        }

        return $findings;
    }
}
