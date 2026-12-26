<?php

declare(strict_types=1);

namespace App\Modules\Network;

use App\Models\User;
use App\Modules\Messages\Contracts\NewsReaders;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Moments\Moment;
use App\Platform\Moments\Owner;
use App\Platform\Moments\ProvidesMoments;
use App\Platform\Moments\Season;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** People who joined through someone's own link, and who said yes to emails with news. Only the first level: they know each other. */
final readonly class NetworkMoments implements ProvidesMoments
{
    private const DAYS = ['joined' => 1, 'first-share' => 7, 'joined-year' => 365];

    public function __construct(private Family $family, private NewsReaders $readers, private ShareTrail $trail) {}

    public function campaigns(): array
    {
        return [...array_keys(self::DAYS), 'network-season'];
    }

    public function reach(string $campaign, Owner $owner): int
    {
        return $this->people($owner)->count();
    }

    public function due(string $campaign, Owner $owner, CarbonImmutable $day): iterable
    {
        $season = Season::on($day);

        if ($campaign === 'network-season' && $season === null) {
            return;
        }

        $on = $day->subDays(self::DAYS[$campaign] ?? 0);
        $people = $this->people($owner)->when($campaign !== 'network-season', fn (Builder $query) => $query->whereBetween('users.created_at', [$on->startOfDay()->utc(), $on->endOfDay()->utc()]));

        foreach ($people->lazyById(300) as $one) {
            if ($campaign !== 'first-share' || $this->trail->numbers($one->id)['links'] === 0) {
                yield new Moment($one->email, $one->firstName(), $campaign === 'network-season' ? "{$season}:{$day->year}" : 'joined', marks: ['season' => (string) $season], link: url('/share'));
            }
        }
    }

    public function sent(string $campaign, Moment $moment): void {}

    public function stopped(Owner $owner, Closure $isThem): void {}

    /** @return Builder<User> */
    private function people(Owner $owner): Builder
    {
        return $this->readers->among($this->family->direct((int) $owner->userId));
    }
}
