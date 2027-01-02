<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Billing\Contracts\PackagePrices;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Boosts\Contracts\BoostPrice;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Rewards\Contracts\BonusPlan;
use App\Platform\Features\Features;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The rule of Wes (2 January 2027): an agent who pays more than 30% of the full package price on top makes a home Featured, with
 * three more photos, and only those stand on top, the highest raise first. A smaller raise, from $25, makes it Boosted: it keeps its place by date, and
 * people find it with "Boosted" in the order. Both stay until the home is sold or withdrawn.
 */
final readonly class Raises implements BoostPrice
{
    /** The share is asked for with a big sum, so rounding does not matter. */
    private const PROBE = 100_000_000;

    /** The SNB is this percent of a package. It tells the price of the package of a home that came without one, such as a sample. */
    private const SNB = 40;

    public function __construct(private Settings $settings, private BonusPlan $plan, private Till $till, private Features $features, private PackagePrices $prices) {}

    public function isOn(): bool
    {
        return (bool) $this->settings->get('boosts.by-snb');
    }

    public function now(): ?array
    {
        $share = $this->isOn() && $this->features->enabled('boosts.on', auth()->user()) ? $this->plan->raise(self::PROBE - (int) round(self::PROBE / 11), self::PROBE, null, true) : null;

        return $share === null || $share < 1 ? null : ['share' => $share, 'least' => (int) $this->settings->get('boosts.least'), 'percent' => (int) $this->settings->get('boosts.featured-from')];
    }

    /**
     * Everything the page needs to count while the agent types.
     *
     * @return array{least: int, percent: int, days: int, base: int, raised: int, package: int, line: int|null, featured: bool, share: int|null, top: int, others: int}
     */
    public function quote(PublicHome $home): array
    {
        $mine = $this->of([$home->id])[$home->id] ?? ['raise' => 0, 'base' => null, 'paid' => 0, 'package' => 0];
        $near = Boost::live()->whereNotNull('raise')->where('postcode', $home->postcode)->where('listing_id', '<>', $home->id)->toBase()->selectRaw('listing_id, sum(raise) as total')->groupBy('listing_id')->pluck('total');
        // The whole SNB, and never less than what the card says already.
        $base = $mine['base'] ?? max(intdiv($this->plan->whole($home->id), 100), (int) ($home->card['bonus'] ?? 0));

        $package = $mine['package'] ?: $this->package($home->id, $base, $this->prices->full([$home->id]));
        $share = $this->share($home);

        return [
            'least' => (int) $this->settings->get('boosts.least'), 'percent' => (int) $this->settings->get('boosts.featured-from'), 'days' => (int) $this->settings->get('boosts.days'),
            'base' => $base, 'raised' => $mine['raise'], 'package' => intdiv($package, 100), 'line' => $this->line($mine['raise'], $mine['paid'], $package, $share), 'featured' => $this->isFeatured($mine['paid'], $package), 'share' => $share, 'top' => (int) $near->max(), 'others' => $near->count(),
        ];
    }

    /** The whole raise in dollars, together with the ones before, from which the home is Featured. Null when nothing can be counted. */
    private function line(int $raised, int $paid, int $package, ?int $share): ?int
    {
        if ($package < 1 || $share === null) {
            return null;
        }

        // More than this, in whole dollars, and what was paid before counts too.
        $dollars = intdiv(intdiv($package * (int) $this->settings->get('boosts.featured-from'), 100) - $paid, 100) + 1;

        return $dollars < 1 ? $raised : $raised + intdiv(($dollars - 1) * $share, self::PROBE) + 1;
    }

    /** What an agent pays so that the SNB goes up by this much: whole dollars, always rounded up. */
    public static function price(int $raise, int $share): int
    {
        return intdiv($raise * 100 * self::PROBE + $share * 100 - 1, $share * 100) * 100;
    }

    public function buy(User $user, ?RoleContext $role, PublicHome $home, int $raise): string
    {
        $quote = $this->quote($home);
        $problem = match (true) {
            $home->market !== 'buy' || $home->status === 'early_access' => 'This is for homes for sale that everyone can see now.',
            $quote['share'] === null => 'The SNB is off now, so it cannot be raised.',
            $raise < $quote['least'] => "The smallest raise is \${$quote['least']}.", default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['raise' => $problem]);
        }

        return $this->till->raise($user, $role, $home->id, 'SNB up by $'.number_format($raise).", {$home->card['address']}", self::price($raise, $quote['share']), $raise, $quote['base'], "/boosts?home={$home->id}");
    }

    /**
     * Homes that went up enough to be Featured, the highest raise first. Two that raised the same: the newer home first.
     *
     * @return list<int>
     */
    public function order(): array
    {
        $all = array_map(intval(...), array_values(Boost::live()->whereNotNull('raise')->toBase()->selectRaw('listing_id, sum(raise) as total')->groupBy('listing_id')->orderByDesc('total')->orderByDesc('listing_id')->limit(5000)->pluck('listing_id')->all()));

        return array_values(array_intersect($all, $this->featured($all)));
    }

    /** @return list<int> every home with a raise now, or a boost by the day that still runs, the last one first */
    public function latest(): array
    {
        return array_map(intval(...), array_values(Boost::live()->where('kind', 'boost')->toBase()->selectRaw('listing_id, max(id) as last')->groupBy('listing_id')->orderByDesc('last')->limit(5000)->pluck('listing_id')->all()));
    }

    /**
     * @param  list<int>  $ids
     * @return list<int> those that went up enough to be Featured
     */
    public function featured(array $ids): array
    {
        return array_keys(array_filter($this->of($ids), fn (array $one): bool => $this->isFeatured($one['paid'], $one['package'])));
    }

    private function isFeatured(int $paid, int $package): bool
    {
        // Without a package price there is nothing to count a percentage from.
        return $package > 0 && $paid * 100 > $package * (int) $this->settings->get('boosts.featured-from');
    }

    /** @param array<int, int> $known home => cents */
    private function package(int $id, int $base, array $known): int
    {
        return $known[$id] ?? intdiv($base * 100 * 100, self::SNB);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{raise: int, base: int|null, paid: int, package: int}>
     */
    private function of(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $all = Boost::live()->whereNotNull('raise')->whereIn('listing_id', $ids)->orderBy('id')->get(['id', 'listing_id', 'raise', 'base', 'paid'])->groupBy('listing_id');
        $prices = $this->prices->full(array_map(intval(...), array_values($all->keys()->all())));

        // A raise that nobody paid for, such as a sample, counts as if it was paid: half of it goes to the people who share.
        return $all->map(fn (Collection $some, int $id): array => ['raise' => (int) $some->sum('raise'), 'base' => $some->first()?->base, 'paid' => (int) $some->sum(fn (Boost $one): int => $one->paid > 0 ? $one->paid : 200 * (int) $one->raise), 'package' => $this->package($id, (int) $some->first()?->base, $prices)])->all();
    }

    /** Of 100,000,000 cents that an agent pays, how many go to the people who share. */
    private function share(PublicHome $home): ?int
    {
        $found = $this->plan->raise(self::PROBE - (int) round(self::PROBE / 11), self::PROBE, "{$home->state} {$home->postcode}", true, $home->id);

        return $found === null || $found < 1 ? null : $found;
    }
}
