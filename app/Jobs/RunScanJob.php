<?php

namespace App\Jobs;

use App\Models\Scan;
use App\Models\Target;
use App\Services\Alerts\AlertService;
use App\Services\Scanner\ScannerManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one full scan off the `scans` queue (rule 28). Unique per target so a
 * second trigger can't stack a duplicate scan while one is in flight.
 */
class RunScanJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1200;   // hard stop; queue worker must allow >= this
    public int $tries = 1;        // scans are not safely retryable

    public function __construct(public int $targetId)
    {
        // Set the queue via the trait's helper — redeclaring the $queue
        // property conflicts with Illuminate\Bus\Queueable and is fatal.
        $this->onQueue('scans');
    }

    public function uniqueId(): string
    {
        return 'scan-target-'.$this->targetId;
    }

    public function handle(ScannerManager $manager, AlertService $alerts): void
    {
        $target = Target::find($this->targetId);
        if (! $target || ! $target->is_active) {
            return;
        }

        $scan = $manager->scan($target);

        // Alert the owner if this scan introduced new critical/high findings.
        $alerts->handleCompletedScan($scan);
    }

    public function failed(Throwable $e): void
    {
        Log::error('negahban.scan_job_failed', [
            'target_id' => $this->targetId, 'error' => $e->getMessage(),
        ]);

        // Mark the most recent running scan for this target as failed so the
        // dashboard doesn't show a perpetual "running" state.
        Scan::where('target_id', $this->targetId)
            ->where('status', 'running')
            ->latest()
            ->first()
            ?->update([
                'status'      => 'failed',
                'error'       => mb_substr($e->getMessage(), 0, 1000),
                'finished_at' => now(),
            ]);
    }
}
