<?php

namespace Tests\Unit;

use App\Models\Target;
use App\Models\User;
use Tests\TestCase;

/**
 * Guards the safety model:
 *   - detection modules (headers, tls, nuclei, backdoor, …) run for anyone;
 *   - exploit-grade intrusive modules (zap_active) run ONLY when the target is
 *     authorized AND owned by an admin — so an invited friend can never point
 *     an aggressive probe at an arbitrary site.
 */
class TargetAuthorizationTest extends TestCase
{
    private function admin(): User
    {
        return new User(['role' => 'admin']);
    }

    private function operator(): User
    {
        return new User(['role' => 'operator']);
    }

    private function target(array $attrs, User $owner): Target
    {
        // Use 'deep' depth by default so these authorization tests aren't also
        // affected by scan-depth filtering (which drops zap_active/nuclei on
        // shallower depths). Depth behaviour is covered by its own test.
        $t = new Target(array_merge(['scan_depth' => 'deep'], $attrs));
        $t->setRelation('user', $owner);

        return $t;
    }

    public function test_unauthorized_target_cannot_run_intrusive(): void
    {
        $t = $this->target([
            'environment'     => 'staging',
            'enabled_modules' => ['headers', 'nuclei', 'zap_active'],
        ], $this->admin()); // authorized_at is null

        $this->assertFalse($t->canRunIntrusive());
        $this->assertNotContains('zap_active', $t->resolvedModules());
        $this->assertContains('headers', $t->resolvedModules());
        // nuclei is detection-only now — it runs even unauthorized.
        $this->assertContains('nuclei', $t->resolvedModules());
    }

    public function test_authorized_admin_staging_may_run_intrusive(): void
    {
        $t = $this->target([
            'environment'     => 'staging',
            'enabled_modules' => ['headers', 'zap_active'],
            'authorized_at'   => now(),
        ], $this->admin());

        $this->assertTrue($t->canRunIntrusive());
        $this->assertContains('zap_active', $t->resolvedModules());
    }

    public function test_non_admin_owner_never_runs_intrusive(): void
    {
        // A friend (operator) with an authorized staging target still cannot
        // run the aggressive module — this is the shared-instance guard.
        $t = $this->target([
            'environment'     => 'staging',
            'enabled_modules' => ['headers', 'nuclei', 'backdoor', 'zap_active'],
            'authorized_at'   => now(),
        ], $this->operator());

        $this->assertFalse($t->canRunIntrusive());
        $this->assertNotContains('zap_active', $t->resolvedModules());
        // …but they still get full detection.
        $this->assertContains('nuclei', $t->resolvedModules());
        $this->assertContains('backdoor', $t->resolvedModules());
    }

    public function test_authorized_production_needs_explicit_active_module(): void
    {
        $passiveOnly = $this->target([
            'environment'     => 'production',
            'enabled_modules' => ['headers', 'tls'],
            'authorized_at'   => now(),
        ], $this->admin());
        $this->assertFalse($passiveOnly->canRunIntrusive());

        $optedIn = $this->target([
            'environment'     => 'production',
            'enabled_modules' => ['headers', 'zap_active'],
            'authorized_at'   => now(),
        ], $this->admin());
        $this->assertTrue($optedIn->canRunIntrusive());
        $this->assertContains('zap_active', $optedIn->resolvedModules());
    }

    public function test_scan_depth_controls_heavy_modules(): void
    {
        $base = ['environment' => 'staging', 'authorized_at' => now()];

        $quick = $this->target($base + ['scan_depth' => 'quick'], $this->admin());
        $this->assertContains('headers', $quick->resolvedModules());      // native, always
        $this->assertContains('dns_email', $quick->resolvedModules());    // native, always
        $this->assertNotContains('nuclei', $quick->resolvedModules());    // heavy — dropped
        $this->assertNotContains('zap_active', $quick->resolvedModules());

        $standard = $this->target($base + ['scan_depth' => 'standard'], $this->admin());
        $this->assertContains('nuclei', $standard->resolvedModules());    // kept
        $this->assertNotContains('zap_active', $standard->resolvedModules()); // still deep-only

        $deep = $this->target($base + ['scan_depth' => 'deep'], $this->admin());
        $this->assertContains('nuclei', $deep->resolvedModules());
        $this->assertContains('zap_active', $deep->resolvedModules());    // authorized admin + deep
    }

    public function test_module_toggles_are_honoured(): void
    {
        // Only headers + tls selected => nothing else runs, even at deep depth.
        $t = $this->target([
            'environment'     => 'staging',
            'authorized_at'   => now(),
            'scan_depth'      => 'deep',
            'enabled_modules' => ['headers', 'tls'],
        ], $this->admin());

        $resolved = $t->resolvedModules();
        $this->assertEqualsCanonicalizing(['headers', 'tls'], $resolved);
    }

    public function test_default_module_set_includes_detection_but_gates_intrusive(): void
    {
        // Authorized admin staging, no explicit list => every module resolves,
        // intrusive included.
        $authed = $this->target([
            'environment'   => 'staging',
            'authorized_at' => now(),
        ], $this->admin());
        $resolved = $authed->resolvedModules();
        $this->assertContains('headers', $resolved);
        $this->assertContains('nuclei', $resolved);
        $this->assertContains('zap_active', $resolved);

        // Unauthorized default target: detection stays, intrusive drops.
        $unauth = $this->target(['environment' => 'production'], $this->admin());
        $this->assertContains('nuclei', $unauth->resolvedModules());
        $this->assertContains('backdoor', $unauth->resolvedModules());
        $this->assertNotContains('zap_active', $unauth->resolvedModules());
    }
}
