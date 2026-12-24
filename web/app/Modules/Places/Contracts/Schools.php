<?php

declare(strict_types=1);

namespace App\Modules\Places\Contracts;

/**
 * Schools of Australia, and the zones of government schools where a state has published them.
 *
 * @phpstan-type School array{slug: string, name: string, suburb: string, state: string, postcode: string, type: string, sector: string, lat: float, lng: float}
 */
interface Schools
{
    /** Homes this close to a school are listed when we do not know its zone. */
    public const NEAR_KM = 2.0;

    /** @return list<array{school: string, stage: string, year: int, slug: string|null}> government schools whose zone holds this place */
    public function zonedFor(float $lat, float $lng): array;

    /** @return list<array{slug: string, name: string, type: string, sector: string, km: float}> the closest for young and for older children, in a straight line */
    public function near(float $lat, float $lng): array;

    /** @return School|null */
    public function find(string $slug): ?array;

    /** @return list<School> as someone types a name */
    public function typed(string $words, int $most): array;

    /**
     * Where a home must be to belong to this school: inside its zone, or close to it when no zone is known.
     *
     * @return array{year: int|null, zones: list<string>, holes: list<string>, lat: float, lng: float}|null shapes are PostgreSQL polygons, longitude first
     */
    public function reach(string $slug): ?array;
}
