<?php

namespace Tests\Feature;

use App\Jobs\RunScanJob;
use App\Models\Target;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ScheduledScanTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::create([
            'name' => 'O', 'email' => 'o@example.com',
            'password' => 'secret-pass', 'role' => 'admin',
        ]);
    }

    public function test_due_daily_target_is_queued_and_off_target_is_not(): void
    {
        Queue::fake();
        $owner = $this->owner();

        $due = Target::create([
            'user_id' => $owner->id, 'name' => 'Due', 'url' => 'https://due.example',
            'environment' => 'production', 'is_active' => true, 'scan_frequency' => 'daily',
            'last_auto_scan_at' => now()->subDays(2),
        ]);
        Target::create([
            'user_id' => $owner->id, 'name' => 'Off', 'url' => 'https://off.example',
            'environment' => 'production', 'is_active' => true, 'scan_frequency' => 'off',
        ]);
        $fresh = Target::create([
            'user_id' => $owner->id, 'name' => 'Fresh', 'url' => 'https://fresh.example',
            'environment' => 'production', 'is_active' => true, 'scan_frequency' => 'daily',
            'last_auto_scan_at' => now()->subHours(2), // not due yet
        ]);

        $this->assertTrue($due->isDueForAutoScan());
        $this->assertFalse($fresh->isDueForAutoScan());

        $this->artisan('negahban:scan-due')->assertSuccessful();

        // Only the due target should have been queued.
        Queue::assertPushed(RunScanJob::class, 1);
        $this->assertNotNull($due->fresh()->last_auto_scan_at);
    }
}
