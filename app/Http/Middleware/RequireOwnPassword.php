<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Someone whose password has run out, or is known to another person, a new one before anything else. After RequireMfa, so that a stranger cannot do it for them. */
class RequireOwnPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->needsNewPassword() || $request->routeIs('own-password', 'own-password.save', 'mfa.*', 'logout', 'filament.admin.auth.logout')) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json(['message' => 'Choose your own password first.'], 403);
        }

        return redirect()->guest(route('own-password'));
    }
}
