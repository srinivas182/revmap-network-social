<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** People who came last week, people who booked, and one private visit that waits for a yes. */
final class InspectionsSamples implements ProvidesSamples
{
    private const NAMES = ['Priya Nair', 'Max Cooper', 'Nina Shah', 'Owen Price', 'Tara Lewis', 'Hugo Vale', 'Ivy Moss', 'Kai Rhodes'];

    public function order(): int
    {
        return 70;
    }

    public function samples(Cast $cast): void
    {
        foreach (['agent', 'agent2', 'agency2', 'manager'] as $key) {
            Hours::query()->create(['user_id' => $cast->person($key)->id, 'is_on' => true, 'days' => Hours::USUAL, 'minutes' => 30, 'notice_hours' => 24]);
        }

        $count = 0;

        foreach ($cast->visits as $at => $visit) {
            foreach (range(0, $at % 4) as $ignored) {
                $starts = CarbonImmutable::parse($visit['starts']);
                $came = $starts->isPast();
                $this->book($visit, $count++, $starts, ['visit_id' => $visit['id'], ...$came ? ['came_at' => $starts->addMinutes(5), 'came_by' => 'qr', 'thanked_at' => $starts->addHours(3)] : []]);
            }
        }

        $buyer = $cast->person('buyer');
        $coming = array_values(array_filter($cast->visits, fn (array $visit): bool => CarbonImmutable::parse($visit['starts'])->isFuture()));

        foreach (array_slice($coming, 0, 2) as $visit) {
            $this->book($visit, $count++, CarbonImmutable::parse($visit['starts']), ['visit_id' => $visit['id'], 'person_id' => $buyer->id, 'name' => $buyer->name, 'email' => $buyer->email]);
        }

        foreach (array_values(array_filter($cast->visits, fn (array $visit): bool => $visit['agent'] === $cast->person('agent')->id)) as $at => $visit) {
            $at < 1 && $this->book($visit, $count++, CarbonImmutable::now('Australia/Melbourne')->next(CarbonImmutable::WEDNESDAY)->setTime(15, 0)->utc(), ['is_private' => true, 'status' => 'asked']);
        }
    }

    /**
     * @param  array{id: int, home: int, agency: int, agent: int, starts: string, ends: string}  $visit
     * @param  array<string, mixed>  $more
     */
    private function book(array $visit, int $at, CarbonImmutable $starts, array $more): void
    {
        Booking::query()->create([
            'token' => Str::random(40), 'listing_id' => $visit['home'], 'agency_id' => $visit['agency'], 'agent_id' => $visit['agent'], 'name' => self::NAMES[$at % 8], 'email' => "visitor{$at}".Cast::DOMAIN, 'phone' => '0400 556 '.str_pad((string) ($at % 1000), 3, '0', STR_PAD_LEFT),
            'agreed' => 'Sample', 'people' => 1 + $at % 3, 'starts_at' => $starts, 'ends_at' => $starts->addMinutes(30), 'status' => 'booked', ...$more,
        ]);
    }
}
