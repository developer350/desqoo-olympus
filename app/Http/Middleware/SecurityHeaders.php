<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Handle an incoming request and attach security headers.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $wasAuthenticated = $request->user() !== null;

        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->is('reset-password', 'reset-password/*')) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        } elseif (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if ($request->isSecure() || app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($wasAuthenticated || $request->user() !== null || $this->isSensitiveAuthRoute($request)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function isSensitiveAuthRoute(Request $request): bool
    {
        return $request->is(
            'login',
            'logout',
            'forgot-password',
            'reset-password',
            'reset-password/*',
            'dashboard',
            'users',
            'users/*',
            'masters',
            'masters/*',
            'api/item-categories',
            'api/item-categories/*',
            'api/units',
            'api/units/*',
            'api/unit-categories',
            'api/unit-categories/*',
        );
    }
}
