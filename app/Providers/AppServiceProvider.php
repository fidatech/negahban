<?php

namespace App\Providers;

use App\Services\Scanner\Support\ProcessRunner;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Single ProcessRunner configured from config (rule 10 timeout).
        $this->app->singleton(ProcessRunner::class, fn () => ProcessRunner::fromConfig());
    }

    public function boot(): void
    {
        // Behind a TLS-terminating proxy, force https URLs in production (rule 6).
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Severity/grade colour helpers, shared with every view (including
        // child @section content, which the layout's own scope can't reach).
        View::share('sevColor', fn ($s) => [
            'critical' => 'text-rose-300 bg-rose-500/15 ring-rose-500/40',
            'high'     => 'text-orange-300 bg-orange-500/15 ring-orange-500/40',
            'medium'   => 'text-amber-300 bg-amber-500/15 ring-amber-500/40',
            'low'      => 'text-sky-300 bg-sky-500/15 ring-sky-500/40',
            'info'     => 'text-slate-300 bg-slate-500/15 ring-slate-500/40',
        ][$s] ?? 'text-slate-300 bg-slate-500/15 ring-slate-500/40');

        View::share('gradeColor', fn ($g) => [
            'A' => 'text-emerald-300 bg-emerald-500/15 ring-emerald-500/40',
            'B' => 'text-lime-300 bg-lime-500/15 ring-lime-500/40',
            'C' => 'text-amber-300 bg-amber-500/15 ring-amber-500/40',
            'D' => 'text-orange-300 bg-orange-500/15 ring-orange-500/40',
            'E' => 'text-rose-300 bg-rose-500/15 ring-rose-500/40',
            'F' => 'text-rose-200 bg-rose-600/20 ring-rose-600/50',
        ][$g] ?? 'text-slate-300 bg-slate-500/15 ring-slate-500/40');
    }
}
