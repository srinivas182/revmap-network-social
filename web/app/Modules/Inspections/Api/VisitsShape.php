<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Api;

use App\Platform\Api\Shape;
use Illuminate\Support\Str;

final class VisitsShape implements Shape
{
    public function of(array $page): array
    {
        $visit = fn (array $one): array => [...self::card($one), 'token' => basename((string) $one['link']), 'gap' => $one['gap'] ?? null];

        return [
            'days' => array_map(fn (array $day): array => ['day' => $day['day'], 'stops' => array_map($visit, $day['stops']), 'google' => $day['google'], 'apple' => $day['apple']], $page['days']),
            'past' => array_map($visit, $page['past']),
        ];
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    public static function card(array $one): array
    {
        return [...array_intersect_key($one, array_flip(['address', 'host', 'start', 'end', 'zone', 'status', 'private', 'people', 'came', 'feedback', 'over'])), 'home' => $one['home'] === null ? null : (int) Str::match('/\d+$/', (string) $one['home'])];
    }
}
