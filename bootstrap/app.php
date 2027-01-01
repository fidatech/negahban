<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trust the reverse proxy / load balancer in front of the app (rule 30).
        $middleware->trustProxies(at: '*');

        $middleware->redirectGuestsTo(fn () => route('login'));

        // Keep the whole app out of search engines — it is shared by link,
        // not meant to be discoverable.
        $middleware->append(\App\Http\Middleware\NoIndex::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
