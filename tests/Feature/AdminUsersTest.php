<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'a@example.com', 'password' => 'secret-pass', 'role' => 'admin']);
    }

    private function operator(string $email = 'op@example.com'): User
    {
        return User::create(['name' => 'Op', 'email' => $email, 'password' => 'secret-pass', 'role' => 'operator']);
    }

    public function test_admin_can_list_users_but_operator_cannot(): void
    {
        $admin = $this->admin();
        $op = $this->operator();

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('op@example.com');
        $this->actingAs($op)->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_admin_can_promote_an_operator(): void
    {
        $admin = $this->admin();
        $op = $this->operator();

        $this->actingAs($admin)
            ->patch(route('admin.users.role', $op), ['role' => 'admin'])
            ->assertRedirect();

        $this->assertSame('admin', $op->fresh()->role);
    }

    public function test_admin_cannot_change_their_own_role_or_delete_self(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.users.role', $admin), ['role' => 'operator']);
        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin)->delete(route('admin.users.destroy', $admin));
        $this->assertNotNull($admin->fresh());
    }

    public function test_admin_can_remove_another_user(): void
    {
        $admin = $this->admin();
        $op = $this->operator('gone@example.com');

        $this->actingAs($admin)->delete(route('admin.users.destroy', $op))->assertRedirect();
        $this->assertDatabaseMissing('users', ['email' => 'gone@example.com']);
    }
}
