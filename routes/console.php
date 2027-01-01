<?php

use App\Jobs\RunScanJob;
use App\Models\Target;
use Illuminate\Support\Facades\Schedule;

// Nightly sweep of the whole fleet (rule 28 — queued, not inline).
// Runs at 02:30; each target is dispatched as its own unique job.
Schedule::call(function () {
    Target::where('is_active', true)->get()
        ->each(fn (Target $t) => RunScanJob::dispatch($t->id));
})->dailyAt('02:30')->name('negahban-nightly-sweep')->withoutOverlapping();
