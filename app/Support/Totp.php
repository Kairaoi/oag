<?php

namespace App\Support;

/** Six-digit codes from an authenticator app (RFC 6238: SHA-1, 30 seconds). */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const SECONDS = 30;

    /** A new 160-bit key, in base32 as the apps expect. */
    public static function newSecret(): string
    {
        $secret = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secret .= self::ALPHABET[ord($byte) & 31];
        }

        return $secret;
    }

    public static function codeAt(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function currentStep(): int
    {
        return intdiv(now()->getTimestamp(), self::SECONDS);
    }

    /**
     * The step the code belongs to, or null when it is wrong. One step either
     * way allows for a phone clock that is a little off.
     */
    public static function matchingStep(string $secret, string $code): ?int
    {
        foreach ([0, -1, 1] as $drift) {
            $step = self::currentStep() + $drift;
            if (hash_equals(self::codeAt($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** What the QR code holds. */
    public static function uri(string $secret, string $account): string
    {
        $issuer = 'OAG Case System';

        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($byte) => chr(bindec($byte)), array_filter(str_split($bits, 8), fn ($byte) => strlen($byte) === 8)));
    }
}
