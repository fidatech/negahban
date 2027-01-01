<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ProcessRunner;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;

/**
 * Wraps Google Lighthouse. Turns the four category scores into findings when
 * they fall below target, and surfaces the worst failing audits (image sizes,
 * render-blocking resources, a11y, etc.) — the "speed & interface" rules.
 */
class LighthouseScanner implements ScannerModule
{
    private const THRESHOLDS = [
        'performance'    => ['min' => 0.80, 'sev' => 'medium'],
        'accessibility'  => ['min' => 0.90, 'sev' => 'medium'],
        'best-practices' => ['min' => 0.90, 'sev' => 'low'],
        'seo'            => ['min' => 0.90, 'sev' => 'low'],
    ];

    public function __construct(private readonly ProcessRunner $runner) {}

    public function slug(): string
    {
        return 'lighthouse';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http')
            && $this->runner->binaryExists(config('negahban.bin.lighthouse'));
    }

    public function run(ScanContext $context): array
    {
        $out = $context->moduleDir($this->slug()).'/report.json';

        $result = $this->runner->run([
            config('negahban.bin.lighthouse'),
            $context->url(),
            '--quiet',
            '--output=json',
            '--output-path='.$out,
            '--only-categories=performance,accessibility,best-practices,seo',
            '--chrome-flags=--headless --no-sandbox --disable-gpu',
            '--max-wait-for-load=45000',
        ], timeout: 180);

        if (! is_file($out)) {
            return [new FindingData(
                module: $this->slug(),
                severity: Severity::Info,
                title: 'Lighthouse did not complete',
                evidence: $result['timedOut'] ? $result['stderr'] : mb_substr($result['stderr'], 0, 1000),
                remediation: 'Confirm lighthouse + Chromium are installed on the scanner host.',
                location: $context->url(),
            )];
        }

        $report = json_decode((string) file_get_contents($out), true) ?: [];
        $cats = $report['categories'] ?? [];
        $audits = $report['audits'] ?? [];
        $findings = [];

        foreach (self::THRESHOLDS as $key => $cfg) {
            $score = $cats[$key]['score'] ?? null;
            if ($score === null || $score >= $cfg['min']) {
                continue;
            }

            // Pull the worst failing audits in this category for evidence.
            $failing = [];
            foreach ($cats[$key]['auditRefs'] ?? [] as $ref) {
                $a = $audits[$ref['id']] ?? null;
                if ($a && isset($a['score']) && $a['score'] !== null && $a['score'] < 0.9 && ! empty($a['title'])) {
                    $failing[] = '• '.$a['title'];
                }
            }

            $findings[] = new FindingData(
                module: $this->slug(),
                severity: Severity::fromLabel($cfg['sev']),
                title: ucwords(str_replace('-', ' ', $key)).' score '.round($score * 100).'/100 (below '.round($cfg['min'] * 100).')',
                description: "Lighthouse scored {$key} at ".round($score * 100).'%.',
                evidence: implode("\n", array_slice(array_unique($failing), 0, 10)) ?: null,
                remediation: $this->remediationFor($key),
                location: $context->url(),
                reference: 'https://web.dev/'.$key,
            );
        }

        return $findings;
    }

    private function remediationFor(string $key): string
    {
        return match ($key) {
            'performance'   => 'Serve WebP images, lazy-load below-the-fold media, enable Brotli/gzip, and cut render-blocking JS/CSS (rules 14-20).',
            'accessibility' => 'Fix contrast, labels and alt text; ensure keyboard and screen-reader support (rule 24).',
            'seo'           => 'Add meta descriptions, valid titles, and crawlable links.',
            default         => 'Address the failing best-practice audits listed above.',
        };
    }
}
