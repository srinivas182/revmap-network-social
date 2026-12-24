<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Six-number codes: ten minutes, five tries, used once. Only a hash is kept. */
final class Codes
{
    private const MINUTES = 10;

    private const TRIES = 5;

    public function make(string $purpose, string $key): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->name($purpose, $key), ['hash' => $this->hash($code), 'tries' => 0], now()->addMinutes(self::MINUTES));

        return $code;
    }

    public function check(string $purpose, string $key, string $code): bool
    {
        $name = $this->name($purpose, $key);

        // One check at a time, so many quick guesses cannot share one try.
        return (bool) Cache::lock($name.':lock', 5)->block(3, function () use ($name, $code): bool {
            $saved = Cache::get($name);

            if (! is_array($saved) || $saved['tries'] >= self::TRIES) {
                return false;
            }

            if (hash_equals($saved['hash'], $this->hash($code))) {
                Cache::forget($name);

                return true;
            }

            Cache::put($name, [...$saved, 'tries' => $saved['tries'] + 1], now()->addMinutes(self::MINUTES));

            return false;
        });
    }

    /** Stops someone filling an inbox or running up the text bill. */
    public function limit(string $to, ?string $ip): void
    {
        foreach (['code-to:'.sha1(Str::lower($to)) => 5, 'code-from:'.sha1((string) $ip) => 200] as $key => $most) {
            if (RateLimiter::tooManyAttempts($key, $most)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

                throw ValidationException::withMessages(['code' => "Too many codes. Please wait {$minutes} ".Str::plural('minute', $minutes).' and try again.']);
            }

            RateLimiter::hit($key, 900);
        }
    }

    private function name(string $purpose, string $key): string
    {
        return "code:{$purpose}:".sha1(Str::lower($key));
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
