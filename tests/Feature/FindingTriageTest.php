<?php

namespace Tests\Feature;

use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FindingTriageTest extends TestCase
{
    use RefreshDatabase;

    private function seedFinding(User $owner): Finding
    {
        $target = Target::create([
            'user_id' => $owner->id, 'name' => 'Site', 'url' => 'https://site.example',
            'environment' => 'production',
        ]);
        $scan = $target->scans()->create(['status' => 'completed', 'score' => 80, 'grade' => 'B']);

        return Finding::create([
            'scan_id' => $scan->id, 'target_id' => $target->id, 'module' => 'headers',
            'severity' => 'medium', 'title' => 'Missing CSP', 'fingerprint' => 'abc',
        ]);
    }

    public function test_owner_can_triage_a_finding(): void
    {
        $owner = User::create([
            'name' => 'Owner', 'email' => 'o@example.com',
            'password' => 'secret-pass', 'role' => 'operator',
        ]);
        $finding = $this->seedFinding($owner);

        $this->actingAs($owner)
            ->post(route('findings.status', $finding), ['status' => 'resolved'])
            ->assertRedirect();

        $this->assertSame('resolved', $finding->fresh()->status);
        $this->assertTrue($finding->fresh()->isDismissed());
    }

    public function test_a_stranger_cannot_triage_anothers_finding(): void
    {
        $owner = User::create([
            'name' => 'Owner', 'email' => 'o2@example.com',
            'password' => 'secret-pass', 'role' => 'operator',
        ]);
        $stranger = User::create([
            'name' => 'Stranger', 'email' => 's@example.com',
            'password' => 'secret-pass', 'role' => 'operator',
        ]);
        $finding = $this->seedFinding($owner);

        $this->actingAs($stranger)
            ->post(route('findings.status', $finding), ['status' => 'ignored'])
            ->assertForbidden();

        $this->assertSame('open', $finding->fresh()->status);
    }
}
