<?php

namespace App\Console\Commands;

use App\Jobs\RunScanJob;
use App\Models\Target;
use App\Services\Scanner\ScannerManager;
use Illuminate\Console\Command;

class ScanCommand extends Command
{
    protected $signature = 'negahban:scan
        {target? : Target id or host (omit to scan all active targets)}
        {--sync : Run inline instead of dispatching to the queue}';

    protected $description = 'Run a Negahban security & quality scan';

    public function handle(ScannerManager $manager): int
    {
        $targets = $this->resolveTargets();

        if ($targets->isEmpty()) {
            $this->error('No matching active targets.');

            return self::FAILURE;
        }

        foreach ($targets as $target) {
            if ($this->option('sync')) {
                $this->line("Scanning <info>{$target->host()}</info> …");
                $scan = $manager->scan($target);
                $this->table(
                    ['Grade', 'Score', 'Critical', 'High', 'Medium', 'Low'],
                    [[
                        $scan->grade, $scan->score,
                        $scan->severityCount('critical'), $scan->severityCount('high'),
                        $scan->severityCount('medium'), $scan->severityCount('low'),
                    ]]
                );
            } else {
                RunScanJob::dispatch($target->id);
                $this->line("Queued scan for <info>{$target->host()}</info>");
            }
        }

        return self::SUCCESS;
    }

    private function resolveTargets()
    {
        $arg = $this->argument('target');

        if (! $arg) {
            return Target::where('is_active', true)->get();
        }

        return Target::where('is_active', true)
            ->where(fn ($q) => $q->where('id', $arg)->orWhere('url', 'like', "%{$arg}%"))
            ->get();
    }
}
