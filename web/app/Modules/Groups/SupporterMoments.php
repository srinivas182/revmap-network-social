<?php

declare(strict_types=1);

namespace App\Modules\Groups;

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

/** People who chose to support a group, and who said yes to emails with news. */
final readonly class SupporterMoments implements ProvidesMoments
{
    public function __construct(private NewsReaders $readers, private ShareTrail $trail) {}

    public function campaigns(): array
    {
        return ['support-thanks', 'support-month', 'support-share', 'support-season'];
    }

    public function reach(string $campaign, Owner $owner): int
    {
        return $this->people($owner)->count();
    }

    public function due(string $campaign, Owner $owner, CarbonImmutable $day): iterable
    {
        $group = Group::query()->where('account_id', $owner->userId)->first();

        if ($group === null || $group->status !== 'live') {
            return;
        }

        $link = url("/groups/{$group->slug()}");
        $all = $this->people($owner);
        $since = fn (int $days) => $all->whereIn('users.id', Person::query()->select('user_id')->where(['group_id' => $group->id, 'role' => 'supporter', 'status' => 'active'])->whereBetween('since', [$day->subDays($days)->startOfDay()->utc(), $day->subDays($days)->endOfDay()->utc()]));
        $isFirstMonday = $day->isMonday() && $day->day <= 7;
        $numbers = $campaign === 'support-month' && $isFirstMonday ? $this->trail->numbers((int) $owner->userId) : null;

        $people = match ($campaign) {
            'support-thanks' => $since(1), 'support-share' => $since(21), 'support-season' => Season::on($day) === null ? null : $all, 'support-month' => ($numbers['people'] ?? 0) > 0 ? $all : null, default => null,
        };
        $helpers = $campaign === 'support-share' ? $this->trail->helpers((int) $owner->userId) : [];

        foreach ($people?->lazyById(300) ?? [] as $one) {
            // Someone who shares already needs no word about how to start.
            if (($helpers[$one->id]['links'] ?? 0) === 0) {
                yield new Moment($one->email, $one->firstName(), match ($campaign) {
                    'support-month' => $day->format('Y-m'), 'support-season' => Season::on($day).":{$day->year}", default => 'since:'.$day->subDays($campaign === 'support-share' ? 21 : 1)->toDateString()
                }, marks: ['season' => (string) Season::on($day), 'people' => number_format($numbers['people'] ?? 0), 'links' => number_format($numbers['links'] ?? 0)], link: $link);
            }
        }
    }

    public function sent(string $campaign, Moment $moment): void {}

    public function stopped(Owner $owner, Closure $isThem): void {}

    /** @return Builder<User> */
    private function people(Owner $owner): Builder
    {
        return $this->readers->among(User::query()->whereIn('users.id', Person::query()->select('user_id')->where(['role' => 'supporter', 'status' => 'active'])->whereIn('group_id', Group::query()->select('id')->where('account_id', $owner->userId))));
    }
}
