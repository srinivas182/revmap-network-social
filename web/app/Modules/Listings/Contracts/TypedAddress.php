<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Modules\Listings\Listings;
use Illuminate\Support\Str;

/** An address as somebody types it. "3/12 Bay Rd, Geelong VIC 3220" and "Unit 3, 12 Bay Road Geelong" are the same place. */
final class TypedAddress
{
    public static function plain(string $address): string
    {
        $words = array_map(fn (string $one): string => Listings::STREETS[$one] ?? $one, explode(' ', self::words($address)));

        return implode(' ', $words);
    }

    public static function same(string $one, string $two): bool
    {
        return self::plain($one) !== '' && self::plain($one) === self::plain($two);
    }

    /** Only the words, without the state and the postcode at the end. */
    public static function words(string $address): string
    {
        $words = trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower((string) preg_replace('/^\s*(unit|apartment|apt|flat)\s+/i', '', $address))));

        return trim((string) preg_replace(['/\s+australia$/', '/\s\d{4}$/', '/\s(vic|nsw|qld|wa|sa|tas|act|nt)$/'], '', $words));
    }
}
