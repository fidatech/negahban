<?php

namespace App\Providers;

use App\Services\Scanner\Support\ProcessRunner;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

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
    }
}
