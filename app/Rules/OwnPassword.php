<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Support\Str;

/** Refuses the practice password, other well-known ones, ones found in data leaks, the person's own name and the password they have now. */
class OwnPassword implements ValidationRule
{
    /** Compared as letters and digits only, so "Password123!" is "password123". */
    private const KNOWN = [
        'password', 'password1', 'password12', 'password123', 'password1234', 'passw0rd', 'passw0rd1', 'passw0rd123',
        '12345678', '123456789', '1234567890', '11111111', '00000000', '87654321', 'qwertyui', 'qwertyuiop', 'qwerty123', 'abcd1234', 'abc12345',
        'admin123', 'admin1234', 'administrator', 'welcome1', 'welcome123', 'letmein123', 'changeme', 'changeme123', 'iloveyou', 'kiribati', 'kiribati123', 'kiribati1', 'tarawa123', 'attorneygeneral',
    ];

    public function __construct(private ?User $user = null)
    {
    }

    public static function isKnown(string $password): bool
    {
        return ! config('auth.practice_passwords') && in_array(self::plain($password), self::KNOWN, true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;
        $own = $this->user ? array_filter([self::plain($this->user->name), self::plain($this->user->email), self::plain(Str::before($this->user->email, '@'))]) : [];
        if (self::isKnown($value) || in_array(self::plain($value), $own, true)) {
            $fail('This password is too easy to guess. Choose another one.');
        } elseif ($this->user && Hash::check($value, $this->user->password)) {
            $fail('This is the password you have now. Choose a new one.');
        } elseif (self::hasLeaked($value)) {
            $fail('This password has appeared in a data leak, so others may know it. Please choose a different one.');
        }
    }

    /** Asks haveibeenpwned.com, sending only the first 5 characters of the hash. If it cannot be reached, the password is accepted. */
    public static function hasLeaked(string $password): bool
    {
        if (! config('auth.check_leaked_passwords') || config('auth.practice_passwords')) {
            return false;
        }

        return ! (new NotPwnedVerifier(Http::getFacadeRoot(), 5))->verify(['value' => $password, 'threshold' => 0]);
    }

    private static function plain(string $text): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower($text));
    }
}
