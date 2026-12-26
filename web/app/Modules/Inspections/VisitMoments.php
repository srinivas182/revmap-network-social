<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Modules\Listings\Contracts\HomeNews;
use App\Modules\Listings\Contracts\HomeStages;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Moments\Moment;
use App\Platform\Moments\Owner;
use App\Platform\Moments\ProvidesMoments;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Who came to see a home, and what changed there since. Only people who said yes to hearing from the agent. */
final readonly class VisitMoments implements ProvidesMoments
{
    public function __construct(private HomeNews $news, private HomeStages $stages, private OpenTimes $times) {}

    public function campaigns(): array
    {
        return ['visit', 'price'];
    }

    public function reach(string $campaign, Owner $owner): int
    {
        return $this->visitors($owner)->distinct()->count('email');
    }

    public function due(string $campaign, Owner $owner, CarbonImmutable $day): iterable
    {
        $people = $this->visitors($owner);

        if ($campaign === 'visit') {
            // Someone may have thanked them by hand already.
            foreach ($people->whereNull('thanked_at')->whereBetween('starts_at', [$day->subDay()->startOfDay()->utc(), $day->subDay()->endOfDay()->utc()])->lazyById(300) as $one) {
                $home = $this->times->home($one->listing_id);

                if ($home !== null) {
                    yield new Moment((string) $one->email, Str::before($one->name, ' '), "visit:{$one->id}", $one->agent_id, null, ['home' => $home->address], link: $one->link().'#after');
                }
            }

            return;
        }

        // Only who came before the price went down. The others saw the new one.
        foreach ((clone $people)->toBase()->distinct()->pluck('listing_id') as $id) {
            $since = $this->stages->stage((int) $id) === 'active' ? $this->news->cheaperSince((int) $id) : null;
            $home = $since === null ? null : $this->times->home((int) $id);

            if ($home === null) {
                continue;
            }

            foreach ((clone $people)->where('listing_id', $id)->where('starts_at', '<', $since)->lazyById(300) as $one) {
                yield new Moment((string) $one->email, Str::before($one->name, ' '), "price:{$id}:".$since->getTimestamp(), $one->agent_id, null, ['home' => $home->address, 'price' => $home->price], [(int) $id]);
            }
        }
    }

    public function sent(string $campaign, Moment $moment): void
    {
        $campaign === 'visit' && Booking::query()->whereKey((int) Str::after($moment->occasion, ':'))->whereNull('thanked_at')->update(['thanked_at' => now()]);
    }

    public function stopped(Owner $owner, Closure $isThem): void {}

    /** @return Builder<Booking> who came in the last 60 days */
    private function visitors(Owner $owner): Builder
    {
        return Booking::query()->whereNotNull('came_at')->whereNotNull('email')->whereNotNull('agreed')->whereNull('cleared_at')->where('starts_at', '>', now()->subDays(60))
            ->when($owner->agencyId === null, fn (Builder $query) => $query->whereNull('agency_id')->where('agent_id', $owner->userId), fn (Builder $query) => $query->where('agency_id', $owner->agencyId)->when($owner->userId !== null, fn (Builder $one) => $one->where('agent_id', $owner->userId)));
    }
}
