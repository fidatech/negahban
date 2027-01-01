<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_for_authenticated_user(): void
    {
        // Regression: the dashboard view uses the shared $sevColor/$gradeColor
        // helpers. If they aren't shared app-wide this 500s after login.
        $user = User::create([
            'name'     => 'Tester',
            'email'    => 'tester@example.com',
            'password' => 'secret-pass',
            'role'     => 'admin',
        ]);

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('Fleet overview');
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }
}
