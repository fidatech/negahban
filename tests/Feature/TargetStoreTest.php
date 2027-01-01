<?php

namespace Tests\Feature;

use App\Models\Target;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TargetStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_target_can_be_added_with_just_a_url(): void
    {
        $user = User::create([
            'name' => 'Op', 'email' => 'op@example.com',
            'password' => 'secret-pass', 'role' => 'operator',
        ]);

        $this->actingAs($user)
            ->post('/targets', ['url' => 'https://example.com'])
            ->assertRedirect(route('targets.index'));

        $target = Target::first();
        $this->assertNotNull($target);
        $this->assertSame('https://example.com', $target->url);
        $this->assertSame('example.com', $target->name);          // derived from host
        $this->assertSame('production', $target->environment);    // defaulted
        $this->assertNull($target->authorized_at);                // passive-only
        $this->assertSame($user->id, $target->user_id);           // owned by creator

        // Detection modules (incl. nuclei + backdoor) run for everyone, but the
        // exploit-grade active injection module never does without authorization.
        $this->assertContains('backdoor', $target->resolvedModules());
        $this->assertContains('nuclei', $target->resolvedModules());
        $this->assertNotContains('zap_active', $target->resolvedModules());
    }

    public function test_a_user_cannot_see_another_users_target(): void
    {
        $owner = User::create([
            'name' => 'Owner', 'email' => 'owner@example.com',
            'password' => 'secret-pass', 'role' => 'admin',
        ]);
        $other = User::create([
            'name' => 'Other', 'email' => 'other@example.com',
            'password' => 'secret-pass', 'role' => 'operator',
        ]);

        $target = Target::create([
            'user_id' => $owner->id, 'name' => 'Secret', 'url' => 'https://secret.example',
            'environment' => 'production',
        ]);

        // The other account neither sees it on the dashboard nor can open it.
        $this->actingAs($other)->get('/')->assertOk()->assertDontSee('secret.example');
        $this->actingAs($other)->get(route('scans.index', $target))->assertForbidden();
        $this->actingAs($other)->post(route('targets.scan', $target))->assertForbidden();
    }
}
