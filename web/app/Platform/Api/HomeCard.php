<?php

declare(strict_types=1);

namespace App\Platform\Api;

use App\Platform\Support\HomeTime;

/** One home as the app draws it. */
final class HomeCard
{
    /**
     * @param  array<string, mixed>|null  $card
     * @return array<string, mixed>|null
     */
    public static function of(?array $card): ?array
    {
        return $card === null ? null : [
            ...array_map(fn (string $key): mixed => $card[$key] ?? null, array_combine($keys = ['id', 'slug', 'address', 'suburb', 'price', 'status', 'statusLabel', 'headline', 'beds', 'baths', 'cars', 'land', 'kind', 'agency', 'agent', 'bonus', 'photoCount', 'visit', 'mark'], $keys)),
            'zone' => HomeTime::zone(preg_match('/\b([A-Z]{2,3}) \d{4}$/', (string) ($card['address'] ?? ''), $found) === 1 ? $found[1] : ''),
            'photos' => array_map(url(...), $card['photos'] ?? []),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $cards
     * @return list<array<string, mixed>|null>
     */
    public static function all(array $cards): array
    {
        return array_values(array_map(self::of(...), $cards));
    }
}
