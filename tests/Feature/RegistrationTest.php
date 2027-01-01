<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_is_closed_without_an_invite_code(): void
    {
        config(['negahban.invite_code' => '']);

        $this->get('/register')->assertNotFound();
    }

    public function test_friend_can_register_with_the_invite_code(): void
    {
        config(['negahban.invite_code' => 'LET-ME-IN-123']);

        $this->get('/register')->assertOk();

        $this->post('/register', [
            'name'                  => 'Friend',
            'email'                 => 'friend@example.com',
            'password'              => 'passw0rd-xyz',
            'password_confirmation' => 'passw0rd-xyz',
            'invite_code'           => 'LET-ME-IN-123',
        ])->assertRedirect(route('dashboard'));

        $user = User::where('email', 'friend@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('operator', $user->role); // friends never get admin
    }

    public function test_wrong_invite_code_is_rejected(): void
    {
        config(['negahban.invite_code' => 'LET-ME-IN-123']);

        $this->post('/register', [
            'name'                  => 'Nope',
            'email'                 => 'nope@example.com',
            'password'              => 'passw0rd-xyz',
            'password_confirmation' => 'passw0rd-xyz',
            'invite_code'           => 'wrong',
        ])->assertSessionHasErrors('invite_code');

        $this->assertDatabaseMissing('users', ['email' => 'nope@example.com']);
    }
}
