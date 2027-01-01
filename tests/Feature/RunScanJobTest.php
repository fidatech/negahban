<?php

namespace Tests\Feature;

use App\Jobs\RunScanJob;
use App\Models\Target;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RunScanJobTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Regression: RunScanJob must load and dispatch without a fatal
     * property-composition error (redeclaring Queueable's $queue). This is
     * what "Scan now" triggers, and it 500'd before the fix.
     */
    public function test_run_scan_job_dispatches_to_the_scans_queue(): void
    {
        Queue::fake();

        $target = Target::create([
            'name' => 'Example', 'url' => 'https://example.com',
            'environment' => 'production',
        ]);

        RunScanJob::dispatch($target->id);

        Queue::assertPushedOn('scans', RunScanJob::class);
    }
}
