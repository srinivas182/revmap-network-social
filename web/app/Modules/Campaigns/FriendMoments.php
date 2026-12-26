<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeNews;
use App\Modules\Listings\Contracts\HomeStages;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Messages\Contracts\NewsReaders;
use App\Platform\Moments\Moment;
use App\Platform\Moments\Owner;
use App\Platform\Moments\ProvidesMoments;
use App\Platform\Moments\Season;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** News of a seller and a buyer for the few people who said yes to it, and of SRE for its members. */
final readonly class FriendMoments implements ProvidesMoments
{
    private const SALE = ['sale-live', 'sale-open', 'sale-price', 'sale-sold'];

    private const MOVE = ['move-soon' => -7, 'move-day' => 0, 'move-party' => 30];

    private const MEMBERS = ['member-first' => 3, 'member-year' => 365];

    public function __construct(private HomeNews $news, private HomeStages $stages, private OpenTimes $times, private NewsReaders $readers) {}

    public function campaigns(): array
    {
        return [...self::SALE, ...array_keys(self::MOVE), ...array_keys(self::MEMBERS), 'member-away', 'member-season'];
    }

    public function reach(string $campaign, Owner $owner): int
    {
        return Str::startsWith($campaign, 'member-') ? $this->readers->among(self::members())->count() : self::friends($owner)->count();
    }

    public function due(string $campaign, Owner $owner, CarbonImmutable $day): iterable
    {
        yield from match (true) {
            Str::startsWith($campaign, 'member-') => $this->toMembers($campaign, $day), isset(self::MOVE[$campaign]) => $this->moving($campaign, $owner, $day), default => $this->selling($campaign, $owner, $day),
        };
    }

    public function sent(string $campaign, Moment $moment): void {}

    public function stopped(Owner $owner, Closure $isThem): void
    {
        // SRE itself writes to members, so a stop there also ends its other news.
        foreach ($owner->isSre() ? $this->readers->among(self::members())->lazyById(1000) : [] as $one) {
            $isThem($one->email) && $this->readers->stop($one->id);
        }

        foreach ($owner->agencyId === null && ! $owner->isSre() ? self::friends($owner)->get() : [] as $one) {
            $isThem($one->email) && $one->update(['said_no_at' => now()]);
        }
    }

    /** @return Builder<Friend> */
    public static function friends(Owner $owner): Builder
    {
        return Friend::query()->where('user_id', $owner->userId)->whereNotNull('said_yes_at')->whereNull('said_no_at');
    }

    /** @return Builder<User> */
    private static function members(): Builder
    {
        return User::query()->where('is_group', false)->whereNotNull('email_verified_at');
    }

    /** @return iterable<Moment> */
    private function selling(string $campaign, Owner $owner, CarbonImmutable $day): iterable
    {
        $seller = User::query()->find($owner->userId);
        $friends = self::friends($owner)->get();

        foreach ($seller === null || $friends->isEmpty() ? [] : $this->homes($seller, $campaign, $day) as $id) {
            $home = $this->times->home($id);
            $live = $this->stages->stage($id) === 'active' || $this->stages->stage($id) === 'under_offer';
            $since = $this->news->cheaperSince($id);
            $open = $campaign === 'sale-open' ? ($this->news->of($id)['open'] ?? null) : null;
            $occasion = match ($campaign) {
                'sale-live' => $live && ($this->news->who($id)['publishedAt'] ?? null)?->isAfter($day->subDays(2)) ? "live:{$id}" : null, 'sale-open' => $day->isThursday() && $live && $open !== null ? "open:{$id}:{$day->toDateString()}" : null,
                'sale-price' => $live && $since !== null ? "price:{$id}:{$since->getTimestamp()}" : null, default => $this->stages->stage($id) === 'sold' ? "sold:{$id}" : null,
            };

            if ($home === null || $occasion === null) {
                continue;
            }

            foreach ($friends as $one) {
                yield new Moment($one->email, Str::before($one->name, ' '), $occasion, marks: ['home' => $home->address, 'price' => $home->price, 'open' => Str::after((string) $open, 'Open ')], homes: [$id]);
            }
        }
    }

    /** @return list<int> homes that this seller has for sale, or sold in the last days */
    private function homes(User $seller, string $campaign, CarbonImmutable $day): array
    {
        $role = new RoleContext('campaign', Role::Seller, true);

        return $campaign === 'sale-sold' ? $this->news->soldBy($seller->id, $day->subDays(3), $day->endOfDay()) : array_keys($this->times->sales($seller, $role));
    }

    /** @return iterable<Moment> */
    private function moving(string $campaign, Owner $owner, CarbonImmutable $day): iterable
    {
        $move = DB::table('campaign_moves')->where(['user_id' => $owner->userId, 'moves_on' => $day->subDays(self::MOVE[$campaign])->toDateString()])->first();

        if ($move === null) {
            return;
        }

        foreach (self::friends($owner)->lazyById(100) as $one) {
            yield new Moment($one->email, Str::before($one->name, ' '), "move:{$move->moves_on}", marks: ['address' => Crypt::decryptString($move->address), 'day' => CarbonImmutable::parse($move->moves_on)->format('l j F')]);
        }
    }

    /** @return iterable<Moment> */
    private function toMembers(string $campaign, CarbonImmutable $day): iterable
    {
        $season = Season::on($day);
        $between = fn (int $days): array => [$day->subDays($days)->startOfDay()->utc(), $day->subDays($days)->endOfDay()->utc()];
        $people = match (true) {
            isset(self::MEMBERS[$campaign]) => self::members()->whereBetween('users.created_at', $between(self::MEMBERS[$campaign])), $campaign === 'member-away' => self::members()->whereBetween('users.last_seen_at', $between(60)), $season !== null => self::members(), default => null,
        };

        foreach ($people === null ? [] : $this->readers->among($people)->lazyById(300) as $one) {
            yield new Moment($one->email, $one->firstName(), match (true) {
                isset(self::MEMBERS[$campaign]) => 'joined', $campaign === 'member-away' => "away:{$one->last_seen_at?->toDateString()}", default => "{$season}:{$day->year}"
            }, marks: ['season' => (string) $season], link: url('/dashboard'));
        }
    }
}
