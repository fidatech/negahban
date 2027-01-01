<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;

/**
 * Checks the domain's email & DNS hardening using native DNS lookups only:
 * SPF, DMARC and CAA. A missing or weak SPF/DMARC lets anyone spoof email
 * from the domain; a missing CAA record lets any CA issue a cert for it.
 * Read-only DNS queries — nothing is sent to the site.
 */
class DnsEmailScanner implements ScannerModule
{
    public function slug(): string
    {
        return 'dns_email';
    }

    public function supports(ScanContext $context): bool
    {
        return function_exists('dns_get_record') && $context->host() !== '';
    }

    public function run(ScanContext $context): array
    {
        $host = $this->registrableHost($context->host());
        $findings = [];

        // --- SPF -------------------------------------------------------------
        $txt = @dns_get_record($host, DNS_TXT) ?: [];
        $spf = null;
        foreach ($txt as $rec) {
            $val = $rec['txt'] ?? ($rec['entries'][0] ?? '');
            if (stripos($val, 'v=spf1') === 0) {
                $spf = $val;
                break;
            }
        }
        if ($spf === null) {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Medium,
                title: 'No SPF record',
                description: 'The domain has no SPF record, so anyone can send email claiming to be from it.',
                evidence: "No v=spf1 TXT record on {$host}",
                remediation: 'Publish an SPF TXT record listing your real mail senders, ending in -all (hard fail), e.g. "v=spf1 include:_spf.google.com -all".',
                location: $host, reference: 'SPF',
            );
        } elseif (preg_match('/[~+?]all\b/', $spf) || str_contains($spf, '+all')) {
            $soft = str_contains($spf, '+all');
            $findings[] = new FindingData(
                module: $this->slug(), severity: $soft ? Severity::High : Severity::Low,
                title: $soft ? 'SPF allows any sender (+all)' : 'SPF uses a soft/neutral fail',
                description: 'The SPF policy does not hard-fail unauthorized senders.',
                evidence: $spf,
                remediation: 'End the SPF record with -all so unlisted senders are rejected.',
                location: $host, reference: 'SPF',
            );
        }

        // --- DMARC -----------------------------------------------------------
        $dmarcRecs = @dns_get_record('_dmarc.'.$host, DNS_TXT) ?: [];
        $dmarc = null;
        foreach ($dmarcRecs as $rec) {
            $val = $rec['txt'] ?? ($rec['entries'][0] ?? '');
            if (stripos($val, 'v=DMARC1') === 0) {
                $dmarc = $val;
                break;
            }
        }
        if ($dmarc === null) {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Medium,
                title: 'No DMARC record',
                description: 'Without DMARC, receivers have no policy for handling spoofed mail from your domain.',
                evidence: "No TXT record at _dmarc.{$host}",
                remediation: 'Publish a DMARC record, starting at "v=DMARC1; p=none; rua=mailto:you@domain" to monitor, then move to p=quarantine and p=reject.',
                location: '_dmarc.'.$host, reference: 'DMARC',
            );
        } elseif (preg_match('/p=\s*none/i', $dmarc)) {
            $findings[] = new FindingData(
                module: $this->slug(), severity: Severity::Low,
                title: 'DMARC policy is p=none (monitor only)',
                description: 'DMARC is present but not enforcing — spoofed mail is still delivered.',
                evidence: $dmarc,
                remediation: 'After reviewing reports, tighten the policy to p=quarantine and then p=reject.',
                location: '_dmarc.'.$host, reference: 'DMARC',
            );
        }

        // --- CAA -------------------------------------------------------------
        if (defined('DNS_CAA')) {
            $caa = @dns_get_record($host, DNS_CAA) ?: [];
            if (empty($caa)) {
                $findings[] = new FindingData(
                    module: $this->slug(), severity: Severity::Low,
                    title: 'No CAA record',
                    description: 'Any certificate authority can issue a TLS certificate for this domain.',
                    evidence: "No CAA record on {$host}",
                    remediation: 'Add a CAA record naming the CA(s) you use, e.g. 0 issue "letsencrypt.org".',
                    location: $host, reference: 'CAA',
                );
            }
        }

        return $findings;
    }

    /** Strip a leading www. so we query the registrable domain. */
    private function registrableHost(string $host): string
    {
        return preg_replace('/^www\./i', '', $host);
    }
}
