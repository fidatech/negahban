<?php

use Illuminate\Support\Facades\Schedule;

// Honour each target's own recurring schedule (off / daily / weekly). Runs
// hourly and only queues the targets that are actually due — queued, unique
// per target, so nothing stacks or overlaps (rule 28).
Schedule::command('negahban:scan-due')
    ->hourly()
    ->name('negahban-scan-due')
    ->withoutOverlapping();
