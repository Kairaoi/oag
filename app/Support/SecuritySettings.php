<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\SecuritySettingsChanged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The sign-in rules the administrator changes on the Security settings page.
 * Until one is changed there, it is as in config/auth.php.
 */
class SecuritySettings
{
    public const PERIODS = [0 => 'Never', 525600 => 'Once a year', 262800 => 'Every 6 months'];

    public static function setupCode(): bool
    {
        return (bool) (self::saved('mfa_setup_code') ?? config('auth.mfa_setup_code'));
    }

    /** How long a password lasts, in minutes; 0 is for ever. */
    public static function passwordMinutes(): int
    {
        return (int) (self::saved('password_expires_minutes') ?? config('auth.password_expires_minutes'));
    }

    public static function periodLabel(int $minutes): string
    {
        return self::PERIODS[$minutes] ?? "Every $minutes minutes (testing only)";
    }

    public static function save(bool $setupCode, int $passwordMinutes): void
    {
        $changes = [];
        if ($setupCode !== self::setupCode()) {
            $changes['mfa_setup_code'] = 'Setup code to connect a phone: ' . ($setupCode ? 'turned on' : 'turned off');
        }
        if ($passwordMinutes !== self::passwordMinutes()) {
            $changes['password_expires_minutes'] = 'Passwords run out: was ' . Str::lower(self::periodLabel(self::passwordMinutes())) . ', now ' . Str::lower(self::periodLabel($passwordMinutes));
        }
        if ($changes === []) {
            return;
        }

        $values = ['mfa_setup_code' => (int) $setupCode, 'password_expires_minutes' => $passwordMinutes];
        DB::transaction(function () use ($changes, $values) {
            foreach (array_keys($changes) as $name) {
                DB::table('settings')->updateOrInsert(['name' => $name], ['value' => $values[$name], 'updated_at' => now()]);
            }
            $notice = new SecuritySettingsChanged((string) Str::uuid(), implode('. ', $changes), null, auth()->user()->name);
            User::role(['super_admin', 'ag', 'dpp'])->get()->each->notify($notice);
        });
    }

    public static function history(): Collection
    {
        return CaseSteps::history(SecuritySettingsChanged::class);
    }

    /** Signing in must never fail over this, so a problem here means the default. */
    private static function saved(string $name): ?string
    {
        return rescue(fn () => DB::table('settings')->where('name', $name)->value('value'), null, false);
    }
}
