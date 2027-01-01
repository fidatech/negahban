<?php

namespace App\Console\Commands;

use App\Jobs\RunScanJob;
use App\Models\Target;
use Illuminate\Console\Command;

/**
 * Dispatches scans for every target whose recurring schedule is due. Meant to
 * be run on a cron/timer (every hour is plenty — it checks each target's own
 * daily/weekly interval).
 */
class ScanDueCommand extends Command
{
    protected $signature = 'negahban:scan-due';

    protected $description = 'Queue scans for targets whose daily/weekly schedule is due';

    public function handle(): int
    {
        $due = Target::where('is_active', true)
            ->whereIn('scan_frequency', ['daily', 'weekly'])
            ->get()
            ->filter(fn (Target $t) => $t->isDueForAutoScan());

        foreach ($due as $target) {
            RunScanJob::dispatch($target->id);
            $target->forceFill(['last_auto_scan_at' => now()])->save();
            $this->info("Queued scheduled scan for {$target->name} ({$target->host()}).");
        }

        $this->info('Scheduled scan check complete — '.$due->count().' queued.');

        return self::SUCCESS;
    }
}
