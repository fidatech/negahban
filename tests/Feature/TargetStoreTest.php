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
        $this->assertNotContains('nuclei', $target->resolvedModules());
    }
}
