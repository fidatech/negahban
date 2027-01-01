<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Detects front-end libraries pinned to old major versions by reading the
 * script URLs on the page (e.g. jquery-1.12.4, bootstrap@3). Old majors carry
 * known XSS/prototype-pollution issues. Heuristic and passive — one GET.
 */
class OutdatedJsScanner implements ScannerModule
{
    /** library => [regex capturing version, minimum safe MAJOR, reference] */
    private array $libs = [
        'jQuery'        => ['#jquery[.-]?(\d+)\.(\d+)\.(\d+)#i', 3, 'jQuery < 3 has known XSS (CVE-2015-9251, CVE-2019-11358).'],
        'jQuery UI'     => ['#jquery-ui[.-]?(\d+)\.(\d+)\.(\d+)#i', 1, 'jQuery UI < 1.13 has XSS issues.'],
        'Bootstrap'     => ['#bootstrap[.@-]?(\d+)\.(\d+)\.(\d+)#i', 4, 'Bootstrap 3 has known XSS in data-* attributes (CVE-2018-14041 etc).'],
        'AngularJS'     => ['#angular[.-]?(\d+)\.(\d+)\.(\d+)#i', 99, 'AngularJS (1.x) is end-of-life and unpatched — migrate to modern Angular.'],
        'Moment.js'     => ['#moment[.-]?(\d+)\.(\d+)\.(\d+)#i', 99, 'Moment.js is in maintenance mode; consider a supported date library.'],
        'Lodash'        => ['#lodash[.-]?(\d+)\.(\d+)\.(\d+)#i', 4, 'Lodash < 4.17.21 has prototype-pollution (CVE-2019-10744).'],
    ];

    public function slug(): string
    {
        return 'outdated_js';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $client = new Client([
            'timeout'     => config('negahban.http_timeout', 15),
            'http_errors' => false,
            'headers'     => ['User-Agent' => 'Negahban/1.0 (+security-audit; authorized)'],
        ]);

        try {
            $html = (string) $client->get($context->url())->getBody();
        } catch (GuzzleException) {
            return [];
        }

        // Only look at script src URLs to reduce false positives.
        preg_match_all('/<script[^>]+src\s*=\s*["\']([^"\']+)["\']/i', $html, $m);
        $srcs = $m[1] ?? [];
        $haystack = implode("\n", $srcs);

        $findings = [];
        foreach ($this->libs as $name => [$regex, $minMajor, $note]) {
            if (! preg_match($regex, $haystack, $v)) {
                continue;
            }
            $major = (int) $v[1];
            $version = $v[1].'.'.($v[2] ?? '0').'.'.($v[3] ?? '0');
            $eol = $minMajor === 99;

            if ($eol || $major < $minMajor) {
                $findings[] = new FindingData(
                    module: $this->slug(),
                    severity: $eol || $major < $minMajor - 0 ? Severity::Medium : Severity::Low,
                    title: "Outdated library: {$name} {$version}",
                    description: $note,
                    evidence: $this->matchedSrc($srcs, $name),
                    remediation: "Upgrade {$name} to a current, supported release and re-test.",
                    location: $context->url(),
                    reference: 'A06:2021 Vulnerable Components',
                );
            }
        }

        return $findings;
    }

    private function matchedSrc(array $srcs, string $name): string
    {
        $key = strtolower(explode(' ', $name)[0]);
        foreach ($srcs as $s) {
            if (stripos($s, $key) !== false) {
                return $s;
            }
        }

        return $srcs[0] ?? '';
    }
}
