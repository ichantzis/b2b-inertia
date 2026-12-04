<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard features that act on the whole platform (shared catalog, Pictufy files):
 * only platform admins of the original shop. Use after the `admin` middleware.
 */
class PlatformAdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isPlatformAdmin(), 403, 'Only the platform administrator can do this.');

        return $next($request);
    }
}
