<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Finds stays for a place, days, guests and wishes. Only homes that are free on every night come back. */
final readonly class Finder
{
    /** How far around a town we look, in kilometres. Holiday homes often stand a little outside. */
    private const AROUND = 50;

    /** More than anyone reads. The price depends on the days, so it is worked out here and not in the database. */
    private const MOST = 600;

    public function __construct(private Nights $nights, private PlaceFinder $places) {}

    public function slug(Stay $stay): string
    {
        return $this->places->slug((string) $stay->suburb, (string) $stay->state, (string) $stay->postcode);
    }

    public function place(?string $slug): ?Suburb
    {
        return $slug === null ? null : ($this->places->named([$slug])[$slug] ?? null);
    }

    /**
     * @param  array{kind: string|null, has: list<string>, most: int|null, rooms: int|null, sort: string}  $wish
     * @return Collection<int, array{stay: Stay, price: array{nights: int, cleaning: int, total: int, now: int|null, off: int}|null, from: int|null, away: float|null}>
     */
    public function find(?Suburb $place, Trip $trip, array $wish): Collection
    {
        $query = Stay::query()->with('photos')->where('status', 'live')->where('guests', '>=', $trip->guests);
        $trip->arrive !== null && $trip->leave !== null && $this->nights->freeOnly($query, $trip->arrive, $trip->leave)->where('min_nights', '<=', $trip->nights());
        $wish['kind'] === null || $query->where('kind', $wish['kind']);
        $wish['rooms'] === null || $query->where('bedrooms', '>=', $wish['rooms']);

        foreach ($wish['has'] as $feature) {
            $query->whereJsonContains('features', $feature);
        }

        if ($place !== null) {
            $up = self::AROUND / 111;
            $side = self::AROUND / (111 * max(0.3, cos(deg2rad($place->lat))));
            $query->where(fn (Builder $any) => $any->where(['suburb' => $place->name, 'postcode' => $place->postcode])->orWhere(fn (Builder $near) => $near->whereBetween('near_lat', [$place->lat - $up, $place->lat + $up])->whereBetween('near_lng', [$place->lng - $side, $place->lng + $side])));
        }

        return $query->orderByDesc('live_at')->orderByDesc('id')->limit(self::MOST)->get()->toBase()
            ->map(fn (Stay $one): array => ['stay' => $one, 'price' => $trip->nights() === 0 ? null : Price::whole($one, $trip->nights()), 'from' => Price::from($one), 'away' => $place === null ? null : $this->away($place, $one)])
            ->filter(fn (array $one): bool => $wish['most'] === null || $this->night($one, $trip) <= $wish['most'])
            ->sort(fn (array $a, array $b): int => $this->order($wish['sort'], $trip, $a, $b))->values();
    }

    /** @return list<array{slug: string, name: string, stays: int}> where the most homes are */
    public function towns(int $most = 12): array
    {
        return array_values(Stay::query()->toBase()->where('status', 'live')->selectRaw('suburb, state, postcode, count(*) as total')->groupBy('suburb', 'state', 'postcode')->orderByDesc('total')->orderBy('suburb')->limit($most)->get()
            ->map(fn (object $one): array => ['slug' => $this->places->slug((string) $one->suburb, (string) $one->state, (string) $one->postcode), 'name' => "{$one->suburb} {$one->state}", 'stays' => (int) $one->total])->all());
    }

    /**
     * @param  array{stay: Stay, price: array{nights: int, cleaning: int, total: int, now: int|null, off: int}|null, from: int|null, away: float|null}  $a
     * @param  array{stay: Stay, price: array{nights: int, cleaning: int, total: int, now: int|null, off: int}|null, from: int|null, away: float|null}  $b
     */
    private function order(string $sort, Trip $trip, array $a, array $b): int
    {
        // In the town itself first, then the homes around it.
        $near = fn (array $one): int => $one['away'] === null || $one['away'] < 6 ? 0 : 1;

        return match ($sort) {
            'low' => $this->night($a, $trip) <=> $this->night($b, $trip),
            'high' => $this->night($b, $trip) <=> $this->night($a, $trip),
            // The newest day first. Homes of the same day stand in the order of what was paid.
            'new' => $b['stay']->live_at?->toDateString() <=> $a['stay']->live_at?->toDateString(),
            default => $near($a) <=> $near($b),
        } ?: self::better($a['stay'], $b['stay']);
    }

    /** Featured homes first, then what was added to the fee, then the newest. */
    public static function better(Stay $a, Stay $b): int
    {
        return ($b->isFeatured() <=> $a->isFeatured()) ?: ($b->lift() <=> $a->lift()) ?: ($b->live_at <=> $a->live_at) ?: ($b->id <=> $a->id);
    }

    /** @param array{stay: Stay, price: array{nights: int, cleaning: int, total: int, now: int|null, off: int}|null, from: int|null, away: float|null} $one */
    private function night(array $one, Trip $trip): int
    {
        // Without a price the owner wants to be asked. Such a home comes last, and no limit lets it in.
        return $one['price'] !== null ? (int) round($one['price']['total'] / $trip->nights()) : ($trip->nights() > 0 ? PHP_INT_MAX : ($one['from'] ?? PHP_INT_MAX));
    }

    private function away(Suburb $place, Stay $stay): ?float
    {
        if ($stay->suburb === $place->name && $stay->postcode === $place->postcode) {
            return 0.0;
        }

        return $stay->near_lat === null ? null : round(hypot(((float) $stay->near_lat - $place->lat) * 111, ((float) $stay->near_lng - $place->lng) * 111 * cos(deg2rad($place->lat))), 1);
    }
}
