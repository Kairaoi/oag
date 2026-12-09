<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out anyone the administrator has blocked, however they signed in. */
class RejectBlocked
{
    private const MESSAGE = 'This account is blocked. Please ask the administrator.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->blocked_at) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return redirect()->route('login')->withErrors(['email' => self::MESSAGE]);
    }
}
