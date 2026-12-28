<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A phone number that somebody can really be called on: Australian, or from another country with its + in front. */
final class PhoneNumber implements ValidationRule
{
    public const WORDS = 'Please enter a valid phone number with the right number of digits, such as 0412 345 678.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        self::isRight($value) || $fail(self::WORDS);
    }

    public static function isRight(mixed $value): bool
    {
        if (! is_string($value) || mb_strlen($value) > 25 || preg_match('/^\+?[0-9() .-]+$/', trim($value)) !== 1) {
            return false;
        }

        $digits = (string) preg_replace('/[^\d+]/', '', $value);
        // +61 (0)412 is how some people write it.
        $local = (string) preg_replace('/^(?:\+61|0061|61(?=[2-478]\d{8}$))0?/', '0', $digits);

        return preg_match('/^0[23478]\d{8}$/', $local) === 1 || preg_match('/^(?:13\d{4}|1[38]00\d{6})$/', $digits) === 1 || (preg_match('/^\+[1-9]\d{7,14}$/', $digits) === 1 && ! str_starts_with($digits, '+61'));
    }
}
