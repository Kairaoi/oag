<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Signing in with a code from an authenticator app. The administrator turns it
 * on for a user and gives them a setup code in person. The user then sets it up
 * once at the next page they open. Without the setup code, anyone who knew the
 * password could connect their own phone first.
 */
class Mfa
{
    public const OFF = 'Off';

    public const WAITING = 'Waiting for setup';

    public const ON = 'On';

    private const SESSION_KEY = 'mfa_passed';

    private const CLEARED = ['mfa_secret' => null, 'mfa_recovery_codes' => null, 'mfa_confirmed_at' => null, 'mfa_last_step' => null];

    public static function state(User $user): string
    {
        return ! $user->mfa_required ? self::OFF : ($user->mfa_confirmed_at ? self::ON : self::WAITING);
    }

    /** The users in one state, as state() works it out. */
    public static function whereState(Builder $query, string $state): Builder
    {
        return match ($state) {
            self::ON => $query->where('mfa_required', true)->whereNotNull('mfa_confirmed_at'),
            self::WAITING => $query->where('mfa_required', true)->whereNull('mfa_confirmed_at'),
            default => $query->where('mfa_required', false),
        };
    }

    /**
     * On and "reset" are the same: the user sets it up again from the start.
     * Returns the setup code to give to that person; it is shown only once.
     */
    public static function requireSetup(User $user): string
    {
        $code = self::randomText() . '-' . self::randomText();
        // Kept where the backup codes go, which replace it once the phone is connected.
        self::save($user, true, 'MFA turned on or reset', [self::hash($code)]);

        return $code;
    }

    public static function needsSetupCode(): bool
    {
        return config('auth.mfa_setup_code');
    }

    public static function isSetupCode(User $user, string $code): bool
    {
        return self::state($user) === self::WAITING && in_array(self::hash($code), $user->mfa_recovery_codes ?? [], true);
    }

    public static function turnOff(User $user): void
    {
        self::save($user, false, 'MFA turned off');
    }

    /** For everyone who does not have it yet; those already using it carry on. Returns the setup codes by user id. */
    public static function requireForAll(): array
    {
        return User::where('mfa_required', false)->orderBy('name')->get()
            ->mapWithKeys(fn (User $user) => [$user->id => self::requireSetup($user)])->all();
    }

    public static function turnOffForAll(): int
    {
        $users = User::where('mfa_required', true)->get()->each(self::turnOff(...));

        return $users->count();
    }

    /** Written straight to the table, so it works even if the stored key can no longer be read. */
    private static function save(User $user, bool $required, string $what, ?array $setupCode = null): void
    {
        User::whereKey($user->id)->update(['mfa_required' => $required, 'mfa_recovery_codes' => $setupCode ? Crypt::encryptString(json_encode($setupCode)) : null] + self::CLEARED);
        Log::info($what, ['user_id' => $user->id, 'by' => auth()->id()]);
    }

    /** Saves the key the user has just proved works. Returns the backup codes, shown once. */
    public static function confirm(User $user, string $secret, int $step): array
    {
        $codes = array_map(fn () => self::randomText() . '-' . self::randomText(), range(1, 8));
        $user->forceFill([
            'mfa_secret' => $secret, 'mfa_last_step' => $step, 'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => array_map(self::hash(...), $codes),
        ])->save();
        Log::info('MFA set up', ['user_id' => $user->id]);

        return $codes;
    }

    /** Checks a code from the app, or a backup code. Either works only once. */
    public static function accepts(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $digits = preg_replace('/\s+/', '', $code);
            if (preg_match('/^\d{6}$/', $digits)) {
                $step = Totp::matchingStep($user->mfa_secret, $digits);
                if ($step === null || $step <= (int) $user->mfa_last_step) {
                    return false;
                }

                return $user->forceFill(['mfa_last_step' => $step])->save();
            }

            $hash = self::hash($code);
            $codes = $user->mfa_recovery_codes ?? [];
            if (! in_array($hash, $codes, true)) {
                return false;
            }
            Log::info('MFA backup code used', ['user_id' => $user->id]);

            return $user->forceFill(['mfa_recovery_codes' => array_values(array_diff($codes, [$hash]))])->save();
        });
    }

    public static function markPassed(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, self::stamp($user));
    }

    /** Only this user's sign-in with the current setup counts, not one from before a reset. */
    public static function passed(Request $request, User $user): bool
    {
        return self::state($user) === self::ON && $request->session()->get(self::SESSION_KEY) === self::stamp($user);
    }

    private static function stamp(User $user): string
    {
        return $user->id . '|' . $user->mfa_confirmed_at->getTimestamp();
    }

    /** Five characters, without the ones that look alike on paper (0 and o, 1, i and l). */
    public static function randomText(): string
    {
        $characters = 'abcdefghjkmnpqrstuvwxyz23456789';

        return implode('', array_map(fn () => $characters[random_int(0, strlen($characters) - 1)], range(1, 5)));
    }

    private static function hash(string $code): string
    {
        // Capitals and the dash do not matter when typing a backup code.
        return hash_hmac('sha256', preg_replace('/[^a-z0-9]/', '', Str::lower($code)), config('app.key'));
    }
}
