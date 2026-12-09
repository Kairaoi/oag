<?php

namespace App\Http\Middleware;

use App\Support\Mfa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A user with MFA switched on sees nothing until they have entered their code. */
class RequireMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->mfa_required || $request->routeIs('mfa.*', 'logout', 'filament.admin.auth.logout') || Mfa::passed($request, $user)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json(['message' => 'Enter your sign-in code first.'], 403);
        }

        return redirect()->guest(route(Mfa::state($user) === Mfa::ON ? 'mfa.challenge' : 'mfa.setup'));
    }
}
