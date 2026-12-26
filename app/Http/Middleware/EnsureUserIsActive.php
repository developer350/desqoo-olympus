<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $sessionVersionMismatch = $user
            && $request->hasSession()
            && $request->session()->has('auth.session_version')
            && (int) $request->session()->get('auth.session_version') !== (int) ($user->session_version ?? 1);

        if (! $user || ! $user->is_active || $user->trashed() || $sessionVersionMismatch) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            Inertia::clearHistory();

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Your account is no longer active.',
                ], 401);
            }

            return redirect()->route('login')->with('status', 'Your account is no longer active.');
        }

        return $next($request);
    }
}
