<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells every crawler to neither index nor follow anything here. Combined with
 * robots.txt (Disallow: /) this keeps Negahban off Google and out of bot
 * crawls — it is meant to be reached by a shared link, not discovered.
 */
class NoIndex
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');

        return $response;
    }
}
