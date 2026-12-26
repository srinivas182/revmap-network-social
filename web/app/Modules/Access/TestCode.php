<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The code 123456, so testers do not wait for an email. Only on a test server. Every account has it there,
 * except the SRE team: their accounts need to be on the list in the server settings.
 * It stands for a code by email or text. It is never a password, and never a code from an authenticator app.
 */
final class TestCode
{
    public const CODE = '123456';

    public static function isOn(): bool
    {
        return (bool) config('access.test_code');
    }

    public static function knows(string $email): bool
    {
        $email = Str::lower($email);

        return self::isOn() && (in_array($email, (array) config('access.test_accounts'), true) || User::query()->where('email', $email)->where('is_staff', true)->doesntExist());
    }

    /** Testers share accounts, so one of them can never lock out the next with a password. The SRE team keeps every step. */
    public static function isOneStep(User $user): bool
    {
        return self::isOn() && ! $user->is_staff;
    }

    /** Someone who joins types it too. Not for an email that has an account already. */
    public static function joins(string $email, string $number): bool
    {
        return self::isOn() && hash_equals(self::CODE, $number) && User::query()->where('email', Str::lower($email))->doesntExist();
    }

    /** Runs when the server starts. A live server with a code that everyone knows must not open at all. */
    public static function refuseOnLive(): void
    {
        if (! self::isOn()) {
            return;
        }

        $name = Str::lower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if (config('app.env') === 'production' || in_array($name, (array) config('access.live_names'), true)) {
            throw new RuntimeException('SRE_TEST_CODE is on, and this is the live server. Take it out of the server settings, then start again.');
        }
    }
}
