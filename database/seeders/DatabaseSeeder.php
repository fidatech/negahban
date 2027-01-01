<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // First admin. Credentials come from env so nothing is hardcoded
        // (rule 2). Override NEGAHBAN_ADMIN_* before seeding in production.
        $email = env('NEGAHBAN_ADMIN_EMAIL', 'admin@negahban.local');

        User::updateOrCreate(
            ['email' => $email],
            [
                'name'     => env('NEGAHBAN_ADMIN_NAME', 'Administrator'),
                'password' => Hash::make(env('NEGAHBAN_ADMIN_PASSWORD', 'change-me-now')),
                'role'     => 'admin',
                'email_verified_at' => now(),
            ],
        );

        $this->command?->warn(
            "Admin user ensured: {$email}. Change the password immediately if you used the default."
        );

        // Add your own domains from the dashboard, or seed them here:
        // $this->call(TargetSeeder::class);
    }
}
