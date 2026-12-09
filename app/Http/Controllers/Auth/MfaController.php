<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Support\Mfa;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class MfaController extends Controller
{
    /** Wrong codes allowed per user, whatever device they come from, and the wait after that. */
    private const TRIES = 5;

    private const WAIT_SECONDS = 900;

    public function setup(Request $request)
    {
        if ($away = $this->notFor($request, Mfa::WAITING)) {
            return $away;
        }

        // Kept in the session until a code proves the phone has it.
        $secret = $this->pendingSecret($request) ?? Totp::newSecret();
        $request->session()->put('mfa_pending', Crypt::encryptString($secret));

        return $this->page('auth.mfa.setup', ['secret' => $secret, 'uri' => Totp::uri($secret, $request->user()->email), 'ownSetup' => Mfa::needsSetupCode() ? $this->ownSetupCode($request) : null, 'askSetupCode' => Mfa::needsSetupCode() && ! $this->ownSetupCode($request)]);
    }

    public function confirm(Request $request)
    {
        if ($away = $this->notFor($request, Mfa::WAITING)) {
            return $away;
        }
        $secret = $this->pendingSecret($request);
        if (! $secret) {
            return redirect()->route('mfa.setup');
        }

        $code = $this->codeFrom($request);
        $this->countTry($request);
        $step = Totp::matchingStep($secret, preg_replace('/\s+/', '', $code));
        if ($step === null) {
            $this->wrongCode();
        }
        if (Mfa::needsSetupCode() && ! Mfa::isSetupCode($request->user(), $this->ownSetupCode($request) ?? (string) $request->input('setup_code'))) {
            throw ValidationException::withMessages(['setup_code' => 'This is not the setup code for ' . $request->user()->name . '. Ask the administrator for it. The 6-digit code was right, but type a new one from your phone.']);
        }

        $codes = Mfa::confirm($request->user(), $secret, $step);
        $this->finish($request);
        $request->session()->forget(['mfa_pending', 'mfa_own_setup']);
        $request->session()->put('mfa_new_codes', Crypt::encrypt($codes));

        return redirect()->route('mfa.codes');
    }

    /** The backup codes, until the user says they are saved. */
    public function codes(Request $request)
    {
        $codes = $request->session()->get('mfa_new_codes');
        if (! $codes || ! Mfa::passed($request, $request->user())) {
            return redirect(RouteServiceProvider::HOME);
        }

        return $this->page('auth.mfa.codes', ['codes' => Crypt::decrypt($codes)]);
    }

    public function codesSaved(Request $request)
    {
        $request->session()->forget('mfa_new_codes');

        return redirect()->intended(RouteServiceProvider::HOME);
    }

    public function challenge(Request $request)
    {
        return $this->notFor($request, Mfa::ON) ?? $this->page('auth.mfa.challenge');
    }

    public function verify(Request $request)
    {
        if ($away = $this->notFor($request, Mfa::ON)) {
            return $away;
        }

        $code = $this->codeFrom($request);
        $this->countTry($request);
        $before = count($request->user()->mfa_recovery_codes ?? []);
        if (! Mfa::accepts($request->user(), $code)) {
            $this->wrongCode();
        }

        $this->finish($request);
        $left = count($request->user()->fresh()->mfa_recovery_codes ?? []);
        $response = redirect()->intended(RouteServiceProvider::HOME);

        return $left < $before
            ? $response->with('success', "You used a backup code. You have $left left. If you lost your phone, ask the administrator to reset your MFA.")
            : $response;
    }

    /** Sends away anyone this page is not for: already signed in fully, or at the other step. */
    private function notFor(Request $request, string $state)
    {
        return Mfa::state($request->user()) !== $state || Mfa::passed($request, $request->user())
            ? redirect(RouteServiceProvider::HOME) : null;
    }

    /** An administrator who turned it on for themselves in this session has the setup code already. */
    private function ownSetupCode(Request $request): ?string
    {
        $own = $request->session()->get('mfa_own_setup');
        $code = $own ? Crypt::decryptString($own) : null;

        return $code && Mfa::isSetupCode($request->user(), $code) ? $code : null;
    }

    private function pendingSecret(Request $request): ?string
    {
        $pending = $request->session()->get('mfa_pending');

        return $pending ? Crypt::decryptString($pending) : null;
    }

    private function codeFrom(Request $request): string
    {
        return $request->validate(['code' => 'required|string|max:20'], ['code.*' => 'Enter the code.'])['code'];
    }

    private function countTry(Request $request): void
    {
        $key = 'mfa:' . $request->user()->id;
        if (RateLimiter::tooManyAttempts($key, self::TRIES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            throw ValidationException::withMessages(['code' => "Too many wrong codes. Try again in $minutes minute(s)."]);
        }
        RateLimiter::hit($key, self::WAIT_SECONDS);
    }

    private function wrongCode(): never
    {
        throw ValidationException::withMessages(['code' => 'That code is not right. Wait for the next code in the app and try again.']);
    }

    private function finish(Request $request): void
    {
        RateLimiter::clear('mfa:' . $request->user()->id);
        Mfa::markPassed($request, $request->user());
    }

    /** These pages hold secrets: the browser must not keep a copy. */
    private function page(string $view, array $data = [])
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store');
    }
}
