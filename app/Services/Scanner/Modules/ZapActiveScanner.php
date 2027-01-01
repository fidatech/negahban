<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Drives an OWASP ZAP daemon (docker-compose `zap` service) through its HTTP
 * API to spider then actively scan the target for injection-class issues
 * (SQLi, XSS, path traversal, etc.). This is the most aggressive module in
 * the suite: marked intrusive, disabled by default (NEGAHBAN_ZAP_ENABLED),
 * and only ever invoked by the manager for authorized targets.
 *
 * It orchestrates ZAP's own, authorized, scanner — it does not craft or send
 * exploit payloads itself.
 */
class ZapActiveScanner implements ScannerModule
{
    private Client $zap;

    public function slug(): string
    {
        return 'zap_active';
    }

    public function supports(ScanContext $context): bool
    {
        return config('negahban.zap.enabled') === true
            && str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $this->zap = new Client([
            'base_uri' => rtrim(config('negahban.zap.base_url'), '/').'/',
            'timeout'  => 30,
        ]);
        $key = config('negahban.zap.api_key');
        $target = $context->url();

        try {
            // 1) Spider to discover the attack surface.
            $scanId = $this->call('JSON/spider/action/scan/', [
                'apikey' => $key, 'url' => $target, 'maxChildren' => 50,
            ])['scan'] ?? null;
            $this->waitFor('JSON/spider/view/status/', ['apikey' => $key, 'scanId' => $scanId], 'status', 600);

            // 2) Active scan the discovered surface.
            $ascanId = $this->call('JSON/ascan/action/scan/', [
                'apikey' => $key, 'url' => $target, 'recurse' => 'true',
                'inScopeOnly' => 'false', 'scanPolicyName' => '',
            ])['scan'] ?? null;
            $this->waitFor('JSON/ascan/view/status/', ['apikey' => $key, 'scanId' => $ascanId], 'status',
                config('negahban.process_timeout', 900));

            // 3) Pull alerts.
            $alerts = $this->call('JSON/core/view/alerts/', [
                'apikey' => $key, 'baseurl' => $target, 'start' => 0, 'count' => 500,
            ])['alerts'] ?? [];
        } catch (GuzzleException $e) {
            return [new FindingData(
                module: $this->slug(),
                severity: Severity::Info,
                title: 'ZAP active scan could not run',
                evidence: mb_substr($e->getMessage(), 0, 1000),
                remediation: 'Confirm the ZAP daemon is reachable at '.config('negahban.zap.base_url').' and the API key matches.',
                location: $target,
            )];
        }

        // Collapse duplicate alerts (same name+url) that ZAP reports per-param.
        $findings = [];
        $seen = [];
        foreach ($alerts as $a) {
            $key2 = ($a['alert'] ?? '').'|'.($a['url'] ?? '');
            if (isset($seen[$key2])) {
                continue;
            }
            $seen[$key2] = true;

            $findings[] = new FindingData(
                module: $this->slug(),
                severity: $this->mapRisk($a['risk'] ?? 'Informational'),
                title: 'ZAP: '.($a['alert'] ?? 'alert'),
                description: strip_tags($a['description'] ?? ''),
                evidence: trim(($a['param'] ? "param: {$a['param']}\n" : '').($a['evidence'] ?? '')),
                remediation: strip_tags($a['solution'] ?? 'See the ZAP alert detail.'),
                location: $a['url'] ?? $target,
                reference: $a['cweid'] ?? null ? 'CWE-'.$a['cweid'] : ($a['reference'] ?? null),
            );
        }

        return $findings;
    }

    private function call(string $path, array $query): array
    {
        $res = $this->zap->get($path, ['query' => $query]);

        return json_decode((string) $res->getBody(), true) ?: [];
    }

    private function waitFor(string $path, array $query, string $field, int $maxSeconds): void
    {
        $deadline = time() + $maxSeconds;
        do {
            $status = (int) ($this->call($path, $query)[$field] ?? 0);
            if ($status >= 100) {
                return;
            }
            sleep(5);
        } while (time() < $deadline);
    }

    private function mapRisk(string $risk): Severity
    {
        return match (strtolower($risk)) {
            'high'          => Severity::High,
            'medium'        => Severity::Medium,
            'low'           => Severity::Low,
            default         => Severity::Info,
        };
    }
}
