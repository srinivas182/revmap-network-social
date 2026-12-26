<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\Listings\Contracts\HomeNews;
use App\Modules\Listings\Contracts\HomeStages;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Moments\Moment;
use App\Platform\Moments\Owner;
use App\Platform\Moments\ProvidesMoments;
use App\Platform\Moments\Season;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** The dates that an agency keeps about its people, and what happens with homes near them. */
final readonly class ContactMoments implements ProvidesMoments
{
    /** Days after the appraisal. */
    private const APPRAISAL = [1, 7, 30];

    private const LIVE = ['coming_soon', 'active', 'under_offer'];

    public function __construct(private AgencyListings $agency, private PublicHomes $homes, private HomeNews $news, private HomeStages $stages, private HomeViews $views) {}

    public function campaigns(): array
    {
        return ['birthday', 'bought', 'sold', 'anniversary', 'new-home', 'review', 'price-update', 'fit', 'season', 'quiet', 'live', 'week', 'appraisal', 'near', 'moved-in', 'settled', 'lease-soon', 'landlord-lease', 'landlord-year', 'yearly'];
    }

    public function reach(string $campaign, Owner $owner): int
    {
        return $this->for($campaign, $this->people($owner))->count();
    }

    /**
     * Everyone who could get it one day.
     *
     * @param  Builder<Contact>  $people
     * @return Builder<Contact>
     */
    private function for(string $campaign, Builder $people): Builder
    {
        return match ($campaign) {
            'birthday' => $people->whereNotNull('birthday'), 'bought', 'anniversary', 'new-home', 'price-update' => $people->whereNotNull('bought_on'), 'sold' => $people->whereNotNull('sold_on'),
            'review' => $people->where(fn (Builder $any) => $any->whereNotNull('bought_on')->orWhereNotNull('sold_on')), 'fit' => $people->whereJsonContains('tags', 'Buyer')->whereNotNull('wish'), 'quiet' => $people->whereNotNull('last_on'),
            'yearly' => $people->whereNotNull('last_on'), 'moved-in', 'settled' => $people->whereJsonContains('tags', 'Renter')->whereNotNull('lease_from'), 'lease-soon' => $people->whereJsonContains('tags', 'Renter')->whereNotNull('lease_until'),
            'landlord-lease' => $people->whereJsonContains('tags', 'Landlord')->whereNotNull('lease_until'), 'landlord-year' => $people->whereJsonContains('tags', 'Landlord')->whereNotNull('lease_from'), 'live', 'week' => $people->whereNotNull('listing_id'), 'appraisal' => $people->whereNotNull('appraised_on')->whereNull('sold_on'),
            'near' => $people->whereNotNull('suburb')->where(fn (Builder $any) => $any->whereJsonContains('tags', 'Owner')->orWhereJsonContains('tags', 'Past buyer')->orWhereJsonContains('tags', 'Landlord')->orWhereJsonContains('tags', 'Seller')), default => $people,
        };
    }

    public function due(string $campaign, Owner $owner, CarbonImmutable $day): iterable
    {
        $people = $this->for($campaign, $this->people($owner));
        $on = $day->toDateString();
        $ago = fn (int $days): string => $day->subDays($days)->toDateString();

        yield from match ($campaign) {
            // Someone born on 29 February has a birthday each year.
            'birthday' => $this->all($people->whereIn('birthday', [$day->format('md'), ...($day->format('md') === '0228' && ! $day->isLeapYear() ? ['0229'] : [])]), $day->format('Y')),
            'bought' => $this->all($people->where('bought_on', $ago(1)), "bought:{$ago(1)}"), 'sold' => $this->all($people->where('sold_on', $ago(1)), "sold:{$ago(1)}"), 'new-home' => $this->all($people->where('bought_on', $ago(30)), "bought:{$ago(30)}"),
            'review' => $this->all($people->where(fn (Builder $any) => $any->where('bought_on', $ago(14))->orWhere('sold_on', $ago(14))), "done:{$ago(14)}"),
            'anniversary' => $this->years($people, $day, 0), 'price-update' => $this->years($people, $day, 6),
            'season' => ($season = Season::on($day)) === null ? [] : $this->all($people, "{$season}:{$day->year}", ['season' => $season]),
            'moved-in' => $this->all($people->where('lease_from', $ago(1)), "lease:{$ago(1)}"), 'settled' => $this->all($people->where('lease_from', $ago(30)), "lease:{$ago(30)}"), 'yearly' => $this->all($people->where('last_on', $ago(365)), "year:{$on}"),
            'lease-soon' => $this->leases($people, $day, 90), 'landlord-lease' => $this->leases($people, $day, 120), 'landlord-year' => $this->years($people, $day, 0, 'lease_from'),
            'quiet' => $this->all($people->where('last_on', $ago(180)), "quiet:{$on}"),
            'appraisal' => $this->appraisals($people, $day), 'fit' => $this->fitting($people, $owner, $day), 'live' => $this->live($people, $day), 'week' => $this->week($people, $day), 'near' => $this->near($people, $owner, $day), default => [],
        };
    }

    public function sent(string $campaign, Moment $moment): void {}

    public function stopped(Owner $owner, Closure $isThem): void
    {
        $mine = Contact::query()->where($owner->agencyId !== null ? ['agency_id' => $owner->agencyId] : ['user_id' => $owner->userId]);

        foreach ((clone $mine)->toBase()->whereNotNull('email')->where('agree', '<>', 'no')->select('id', 'email')->lazyById(2000) as $one) {
            $isThem((string) $one->email) && (clone $mine)->whereKey($one->id)->update(['agree' => 'no']);
        }
    }

    /** @return Builder<Contact> only who may get campaigns */
    private function people(Owner $owner): Builder
    {
        return Contact::query()->whereNotNull('email')->whereIn('agree', ['yes', 'client'])->when($owner->agencyId === null, fn (Builder $query) => $query->where('user_id', $owner->userId), fn (Builder $query) => $query->where('agency_id', $owner->agencyId)->when($owner->userId !== null, fn (Builder $one) => $one->where('agent_id', $owner->userId)));
    }

    /**
     * @param  Builder<Contact>  $people
     * @param  array<string, string>  $marks
     * @return iterable<Moment>
     */
    private function all(Builder $people, string $occasion, array $marks = []): iterable
    {
        foreach ($people->lazyById(500) as $one) {
            yield self::moment($one, $occasion, $marks);
        }
    }

    /**
     * @param  array<string, string>  $marks
     * @param  list<int>  $homes
     */
    private static function moment(Contact $one, string $occasion, array $marks = [], array $homes = [], ?string $link = null): Moment
    {
        return new Moment((string) $one->email, $one->firstName(), $occasion, $one->agent_id, $one->state, ['suburb' => $one->suburb ?? 'your area', ...$marks], $homes, $link);
    }

    /**
     * On the day they moved in, or some months after it, each year.
     *
     * @param  Builder<Contact>  $people
     * @return iterable<Moment>
     */
    private function years(Builder $people, CarbonImmutable $day, int $months, string $since = 'bought_on'): iterable
    {
        foreach ($people->whereRaw($since === 'lease_from' ? "to_char(lease_from + make_interval(months => ?::int), 'MMDD') = ?" : "to_char(bought_on + make_interval(months => ?::int), 'MMDD') = ?", [$months, $day->format('md')])->lazyById(500) as $one) {
            $from = $since === 'lease_from' ? $one->lease_from : $one->bought_on;
            $years = $day->year - (int) $from?->addMonths($months)->year;

            // After six months nobody needs a new price yet.
            if ($years >= 1) {
                yield self::moment($one, "{$from?->toDateString()}:{$day->year}", ['years' => $years === 1 ? '1 year' : "{$years} years"]);
            }
        }
    }

    /**
     * So many days before a lease ends.
     *
     * @param  Builder<Contact>  $people
     * @return iterable<Moment>
     */
    private function leases(Builder $people, CarbonImmutable $day, int $before): iterable
    {
        foreach ($people->where('lease_until', $day->addDays($before)->toDateString())->lazyById(500) as $one) {
            yield self::moment($one, "lease:{$one->lease_until?->toDateString()}", ['until' => (string) $one->lease_until?->format('j F Y')]);
        }
    }

    /**
     * @param  Builder<Contact>  $people
     * @return iterable<Moment>
     */
    private function appraisals(Builder $people, CarbonImmutable $day): iterable
    {
        foreach (self::APPRAISAL as $days) {
            foreach ((clone $people)->where('appraised_on', $day->subDays($days)->toDateString())->lazyById(500) as $one) {
                yield self::moment($one, "appraised:{$one->appraised_on?->toDateString()}:{$days}", ['step' => (string) $days]);
            }
        }
    }

    /**
     * New homes of the agency this week, that fit what a buyer looks for.
     *
     * @param  Builder<Contact>  $people
     * @return iterable<Moment>
     */
    private function fitting(Builder $people, Owner $owner, CarbonImmutable $day): iterable
    {
        if ($owner->agencyId === null || ! $day->isThursday()) {
            return;
        }

        $new = array_values(array_filter(array_map(fn (array $one): ?PublicHome => $this->homes->find($one['id']), $this->agency->records($owner->agencyId, 'added', $day->subDays(7)->startOfDay(), $day->endOfDay())), fn (?PublicHome $one): bool => $one?->market === 'buy'));

        foreach ($new === [] ? [] : $people->lazyById(500) as $one) {
            $wish = $one->wish ?? [];
            $suburbs = array_map(Str::lower(...), $wish['suburbs'] ?? []);
            $fit = array_filter($new, fn (PublicHome $home): bool => ($suburbs === [] || in_array(Str::lower($home->suburb), $suburbs, true)) && (($wish['most'] ?? null) === null || $home->price === null || $home->price <= $wish['most']) && (($wish['beds'] ?? null) === null || $home->beds === null || $home->beds >= $wish['beds']));

            if ($fit !== []) {
                yield self::moment($one, "fit:{$day->toDateString()}", homes: array_slice(array_values(array_map(fn (PublicHome $home): int => $home->id, $fit)), 0, 4));
            }
        }
    }

    /**
     * @param  Builder<Contact>  $people
     * @return iterable<Moment>
     */
    private function live(Builder $people, CarbonImmutable $day): iterable
    {
        foreach ($people->lazyById(500) as $one) {
            $since = in_array($this->stages->stage((int) $one->listing_id), self::LIVE, true) ? ($this->news->who((int) $one->listing_id)['publishedAt'] ?? null) : null;

            if ($since !== null && $since->isAfter($day->subDays(2))) {
                yield self::moment($one, "live:{$one->listing_id}", homes: [(int) $one->listing_id]);
            }
        }
    }

    /**
     * @param  Builder<Contact>  $people
     * @return iterable<Moment>
     */
    private function week(Builder $people, CarbonImmutable $day): iterable
    {
        foreach ($day->isMonday() ? $people->lazyById(500) : [] as $one) {
            if (in_array($this->stages->stage((int) $one->listing_id), self::LIVE, true)) {
                $seen = $this->views->between((int) $one->listing_id, $day->subDays(7)->startOfDay(), $day->startOfDay());

                yield self::moment($one, "week:{$one->listing_id}:{$day->toDateString()}", ['people' => $seen['people'] === 1 ? '1 person' : number_format($seen['people']).' people', 'views' => $seen['views'] === 1 ? 'once' : number_format($seen['views']).' times'], [(int) $one->listing_id]);
            }
        }
    }

    /**
     * @param  Builder<Contact>  $people
     * @return iterable<Moment>
     */
    private function near(Builder $people, Owner $owner, CarbonImmutable $day): iterable
    {
        if ($owner->agencyId === null) {
            return;
        }

        foreach ($this->agency->records($owner->agencyId, 'sold', $day->subDay()->startOfDay(), $day->subDay()->endOfDay()) as $sold) {
            $home = $this->homes->find($sold['id']);

            if ($home === null) {
                continue;
            }

            foreach ((clone $people)->whereRaw('lower(suburb) = ?', [Str::lower($home->suburb)])->where(fn (Builder $any) => $any->whereNull('listing_id')->orWhere('listing_id', '<>', $sold['id']))->lazyById(500) as $one) {
                yield self::moment($one, "near:{$sold['id']}", ['suburb' => $home->suburb], [$sold['id']]);
            }
        }
    }
}
