<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A website that everybody can open: with a real name, not a computer at home or a number. */
final class PublicWebsite implements ValidationRule
{
    public const WORDS = 'This is not a website that people can open. Use one such as https://www.example.com.au';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $host = is_string($value) ? strtolower(rtrim((string) parse_url($value, PHP_URL_HOST), '.')) : '';

        preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?\.)+(?!local$|localhost$|internal$|lan$|home$|arpa$)(?:[a-z]{2,}|xn--[a-z0-9-]+)$/', $host) === 1 || $fail(self::WORDS);
    }
}
