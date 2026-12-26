<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Moments\Moment;
use App\Platform\Moments\Owner;
use App\Platform\Moments\ProvidesMoments;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Jobs that a local business won. The person asked for a quote and said yes, so they are its customer. */
final readonly class JobMoments implements ProvidesMoments
{
    private const DAYS = ['job-thanks' => 1, 'job-review' => 14];

    public function campaigns(): array
    {
        return array_keys(self::DAYS);
    }

    public function reach(string $campaign, Owner $owner): int
    {
        return $this->won($owner)->distinct()->count('email');
    }

    public function due(string $campaign, Owner $owner, CarbonImmutable $day): iterable
    {
        $on = $day->subDays(self::DAYS[$campaign]);

        foreach ($this->won($owner)->whereBetween('ended_at', [$on->startOfDay()->utc(), $on->endOfDay()->utc()])->lazyById(300) as $one) {
            yield new Moment((string) $one->email, Str::before($one->name, ' '), "job:{$one->id}");
        }
    }

    public function sent(string $campaign, Moment $moment): void {}

    public function stopped(Owner $owner, Closure $isThem): void {}

    /** @return Builder<Lead> */
    private function won(Owner $owner): Builder
    {
        return Lead::query()->where('board', Board::ofPerson((int) $owner->userId, 'advert'))->whereNull('cleared_at')->whereNotNull('email')->whereNotNull('ended_at')->whereIn('stage_id', Stage::query()->where('board', Board::ofPerson((int) $owner->userId, 'advert'))->where('kind', 'won')->select('id'));
    }
}
