<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * The code 123456, so testers do not wait for an email. Only on a test server, and only for accounts on its list.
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
        return self::isOn() && in_array(Str::lower($email), (array) config('access.test_accounts'), true);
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
