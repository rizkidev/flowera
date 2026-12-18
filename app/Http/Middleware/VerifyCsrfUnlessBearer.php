<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;

/**
 * CSRF protection for routes that accept either a browser session or a
 * worker Bearer token. Session requests must carry a CSRF token;
 * Bearer-token requests are not cookie-authenticated, so CSRF does
 * not apply to them.
 */
class VerifyCsrfUnlessBearer extends PreventRequestForgery
{
    public function handle($request, Closure $next)
    {
        if ($request instanceof Request
            && preg_match('/^Bearer\s+\S+/i', (string) $request->header('Authorization', ''))) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
