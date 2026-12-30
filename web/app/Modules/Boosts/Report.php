<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Pulse\Contracts\HomeSteps;
use Illuminate\Support\Collection;

/** What each step of Early Access brought, for one home and for each suburb. */
final readonly class Report
{
    public function __construct(private HomeSteps $pulse, private OpenTimes $homes) {}

    /** @return list<array{key: string, from: string, to: string|null, isNow: bool, numbers: array<string, mixed>}> the steps that started already */
    public function steps(int $listingId): array
    {
        $run = Run::query()->where('listing_id', $listingId)->latest('id')->first();
        $phase = Phase::query()->find($listingId);

        if ($run === null) {
            return [];
        }

        $zone = $this->homes->home($listingId)->zone ?? 'Australia/Melbourne';
        $end = $run->ended_at;
        $members = $run->members_at ?? ($phase?->agents_until?->isPast() === true ? $phase->agents_until : null);
        $times = ['agents' => [$run->started_at, $members ?? $run->public_at ?? $end], 'members' => [$members, $run->public_at ?? $end], 'public' => [$run->public_at, $end]];
        $all = [];

        foreach ($times as $key => [$from, $to]) {
            if ($from !== null && ($to === null || $to->gt($from))) {
                $all[] = ['key' => $key, 'from' => $from->toIso8601String(), 'to' => $to?->toIso8601String(), 'isNow' => $to === null, 'numbers' => $this->pulse->between($listingId, $from, $to ?? now()->toImmutable()->addHour(), $zone)];
            }
        }

        return $all;
    }

    /**
     * Where homes come first: no address, only how many there are, in which step, what sold and how fast.
     *
     * @return list<array{suburb: string, state: string, postcode: string, agents: int, members: int, open: int, sold: int, days: int|null}>
     */
    public function areas(): array
    {
        $steps = Phase::query()->get()->keyBy('listing_id');

        return array_values(Run::query()->where('started_at', '>=', now()->subYear())->get()->groupBy(fn (Run $one): string => mb_strtolower("{$one->suburb}|{$one->state}|{$one->postcode}"))->map(function (Collection $some) use ($steps): array {
            $first = $some->firstOrFail();
            $now = $some->whereNull('ended_at');
            $sold = $some->whereIn('how', ['sold', 'let']);
            $in = fn (string $step): int => $now->filter(fn (Run $one): bool => $one->public_at === null && $steps->get($one->listing_id)?->step() === $step)->count();

            return [
                'suburb' => $first->suburb, 'state' => $first->state, 'postcode' => $first->postcode, 'agents' => $in('agents'), 'members' => $in('members'), 'open' => $now->whereNotNull('public_at')->count(), 'sold' => $sold->count(),
                'days' => $sold->isEmpty() ? null : (int) round((float) $sold->avg(fn (Run $one): int => max(1, (int) round($one->started_at->diffInDays($one->ended_at))))),
            ];
        })->filter(fn (array $one): bool => $one['agents'] + $one['members'] + $one['open'] + $one['sold'] > 0)->sortBy([['agents', 'desc'], ['members', 'desc'], ['suburb', 'asc']])->take(200)->all());
    }
}
