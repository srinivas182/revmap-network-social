<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use Carbon\CarbonImmutable;

/** Puts visits in days, with one link for the whole drive, and says when two are too close. */
final class Route
{
    /** Google Maps takes nine stops on the way and one at the end. */
    private const MOST = 10;

    /**
     * @param  list<array{card: array<string, mixed>, start: CarbonImmutable, end: CarbonImmutable, zone: string, address: string}>  $stops  in order
     * @return list<array{day: string, stops: list<array<string, mixed>>, google: string|null, apple: string|null}>
     */
    public static function days(array $stops): array
    {
        $days = [];

        foreach ($stops as $one) {
            $days[$one['start']->setTimezone($one['zone'])->toDateString()][] = $one;
        }

        return array_map(function (string $day, array $all): array {
            // Nobody drives to a video visit.
            $places = array_values(array_unique(array_column(array_filter($all, fn (array $one): bool => ! ($one['card']['byVideo'] ?? false)), 'address')));
            $stops = [];

            foreach ($all as $at => $one) {
                $before = $at === 0 ? null : $all[$at - 1];
                $gap = $before === null || ($one['card']['byVideo'] ?? false) || ($before['card']['byVideo'] ?? false) || $before['address'] === $one['address'] ? null : (int) $before['end']->diffInMinutes($one['start']);
                $stops[] = [...$one['card'], 'gap' => $gap];
            }

            $few = count($places) < 2 || count($places) > self::MOST;

            return [
                'day' => $day, 'stops' => $stops,
                'google' => $few ? null : 'https://www.google.com/maps/dir/?'.http_build_query(['api' => 1, 'travelmode' => 'driving', 'destination' => $places[count($places) - 1], 'waypoints' => implode('|', array_slice($places, 0, -1))]),
                'apple' => $few ? null : 'https://maps.apple.com/?daddr='.implode('+to:', array_map(rawurlencode(...), $places)),
            ];
        }, array_keys($days), $days);
    }
}
