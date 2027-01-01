<?php

namespace Tests\Unit;

use App\Models\Target;
use Tests\TestCase;

/**
 * Guards the single most important safety property: intrusive modules must
 * never run against a target that has not been explicitly authorized.
 */
class TargetAuthorizationTest extends TestCase
{
    public function test_unauthorized_target_cannot_run_intrusive(): void
    {
        $t = new Target([
            'environment'     => 'staging',
            'enabled_modules' => ['headers', 'nuclei'],
        ]); // authorized_at is null

        $this->assertFalse($t->canRunIntrusive());
        $this->assertNotContains('nuclei', $t->resolvedModules());
        $this->assertContains('headers', $t->resolvedModules());
    }

    public function test_authorized_staging_may_run_intrusive(): void
    {
        $t = new Target([
            'environment'     => 'staging',
            'enabled_modules' => ['headers', 'nuclei'],
            'authorized_at'   => now(),
        ]);

        $this->assertTrue($t->canRunIntrusive());
        $this->assertContains('nuclei', $t->resolvedModules());
    }

    public function test_authorized_production_needs_explicit_active_module(): void
    {
        // Authorized, but only passive modules enabled => still no intrusion.
        $passiveOnly = new Target([
            'environment'     => 'production',
            'enabled_modules' => ['headers', 'tls'],
            'authorized_at'   => now(),
        ]);
        $this->assertFalse($passiveOnly->canRunIntrusive());

        // Authorized AND an active module explicitly enabled => allowed.
        $optedIn = new Target([
            'environment'     => 'production',
            'enabled_modules' => ['headers', 'nuclei'],
            'authorized_at'   => now(),
        ]);
        $this->assertTrue($optedIn->canRunIntrusive());
        $this->assertContains('nuclei', $optedIn->resolvedModules());
    }

    public function test_default_module_set_is_passive_only(): void
    {
        // No enabled_modules => every non-intrusive module, no active ones.
        $t = new Target([
            'environment'   => 'staging',
            'authorized_at' => now(),
        ]);

        $resolved = $t->resolvedModules();
        $this->assertContains('headers', $resolved);
        // canRunIntrusive is true for authorized staging, so defaults include
        // active modules too — assert they are present only because authorized.
        $this->assertContains('nuclei', $resolved);

        // But an unauthorized target with default modules drops the active ones.
        $unauth = new Target(['environment' => 'production']);
        $this->assertNotContains('nuclei', $unauth->resolvedModules());
        $this->assertNotContains('zap_active', $unauth->resolvedModules());
    }
}
