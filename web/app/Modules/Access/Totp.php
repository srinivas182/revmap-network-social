<?php

declare(strict_types=1);

namespace App\Modules\Access;

/** Codes from an authenticator app, as in RFC 6238: six numbers, new every 30 seconds. */
final class Totp
{
    private const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const SECONDS = 30;

    public static function secret(): string
    {
        return implode('', array_map(fn (int $byte): string => self::LETTERS[$byte & 31], array_values((array) unpack('C*', random_bytes(32)))));
    }

    public static function step(?int $time = null): int
    {
        return intdiv($time ?? now()->getTimestamp(), self::SECONDS);
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::bytes($secret), true);
        $at = ord($hash[19]) & 15;
        $number = ((ord($hash[$at]) & 127) << 24) | (ord($hash[$at + 1]) << 16) | (ord($hash[$at + 2]) << 8) | ord($hash[$at + 3]);

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** The time the code belongs to, or null. The clock of a phone may be 30 seconds wrong. */
    public static function match(string $secret, string $code): ?int
    {
        foreach ([0, -1, 1] as $away) {
            if (hash_equals(self::code($secret, self::step() + $away), $code)) {
                return self::step() + $away;
            }
        }

        return null;
    }

    /** What the app reads from the QR code. */
    public static function link(string $secret, string $email): string
    {
        return 'otpauth://totp/'.rawurlencode('Social Real Estate:'.$email).'?'.http_build_query(['secret' => $secret, 'issuer' => 'Social Real Estate'], encoding_type: PHP_QUERY_RFC3986);
    }

    private static function bytes(string $secret): string
    {
        $bits = implode('', array_map(fn (string $letter): string => str_pad(decbin((int) strpos(self::LETTERS, $letter)), 5, '0', STR_PAD_LEFT), str_split($secret)));

        return implode('', array_map(fn (string $byte): string => strlen($byte) === 8 ? chr((int) bindec($byte)) : '', str_split($bits, 8)));
    }
}
