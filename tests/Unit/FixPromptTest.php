<?php

namespace Tests\Unit;

use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use Tests\TestCase;

class FixPromptTest extends TestCase
{
    public function test_finding_builds_a_usable_ai_fix_prompt(): void
    {
        $target = new Target(['name' => 'My Site', 'url' => 'https://mysite.example']);
        $finding = new Finding([
            'severity'    => 'high',
            'title'       => 'Missing HSTS',
            'description' => 'No Strict-Transport-Security header.',
            'location'    => 'https://mysite.example',
            'remediation' => 'Add the HSTS header.',
            'reference'   => 'CWE-319',
        ]);

        $prompt = $finding->fixPrompt($target);

        $this->assertStringContainsString('security engineer', $prompt);
        $this->assertStringContainsString('Missing HSTS', $prompt);
        $this->assertStringContainsString('Severity: HIGH', $prompt);
        $this->assertStringContainsString('Add the HSTS header.', $prompt);
        $this->assertStringContainsString('mysite.example', $prompt);
        // It must ask for copy-ready changes and forbid offensive code.
        $this->assertStringContainsString('copy-paste-ready', $prompt);
        $this->assertStringContainsStringIgnoringCase('offensive', $prompt);
    }

    public function test_scan_builds_a_combined_prompt_for_all_findings(): void
    {
        $target = new Target(['name' => 'My Site', 'url' => 'https://mysite.example']);
        $scan = new Scan(['grade' => 'C', 'score' => 62]);
        $scan->setRelation('target', $target);

        $findings = collect([
            new Finding(['severity' => 'high', 'title' => 'Missing HSTS', 'remediation' => 'Add HSTS.']),
            new Finding(['severity' => 'low', 'title' => 'TODO in page', 'remediation' => 'Remove TODO.']),
        ]);

        $prompt = $scan->aggregateFixPrompt($findings);

        $this->assertStringContainsString('FINDING 1 (HIGH)', $prompt);
        $this->assertStringContainsString('FINDING 2 (LOW)', $prompt);
        $this->assertStringContainsString('Missing HSTS', $prompt);
        $this->assertStringContainsString('TODO in page', $prompt);
        $this->assertStringContainsString('mysite.example', $prompt);
    }
}
