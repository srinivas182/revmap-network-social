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
 * The rule of Wes (2 January 2027): an agent who pays 30% of the full package price on top makes a home Featured, with a wide card and
 * three more photos. A smaller raise, from $25, makes it Boosted, with the card it had. Homes with a raise stand above all others, the
 * highest percent first. Both stay until the home is sold or withdrawn.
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
     * @return array{basic: bool, least: int, percent: int, days: int, base: int, raised: int, package: int, line: int|null, first: int|null, featured: bool, share: int|null, top: int, others: int}
     */
    public function quote(PublicHome $home): array
    {
        $mine = $this->of([$home->id])[$home->id] ?? ['raise' => 0, 'base' => null, 'paid' => 0, 'package' => 0];
        $near = array_map(intval(...), array_values(Boost::live()->whereNotNull('raise')->where('postcode', $home->postcode)->where('listing_id', '<>', $home->id)->distinct()->limit(500)->pluck('listing_id')->all()));
        // In hundredths of a percent of the package of each.
        $top = (int) max([0, ...array_map(fn (array $one): int => intdiv(self::percent($one), 100), $this->of($near))]);
        // The whole SNB, and never less than what the card says already.
        $base = $mine['base'] ?? max(intdiv($this->plan->whole($home->id), 100), (int) ($home->card['bonus'] ?? 0));

        $package = $mine['package'] ?: $this->package($home->id, $base, $this->prices->full([$home->id]));
        $isBasic = $this->prices->isBasic($home->id);
        $share = $isBasic ? null : $this->share($home);

        return [
            'basic' => $isBasic, 'least' => (int) $this->settings->get('boosts.least'), 'percent' => (int) $this->settings->get('boosts.featured-from'), 'days' => (int) $this->settings->get('boosts.days'),
            'base' => $base, 'raised' => $mine['raise'], 'package' => intdiv($package, 100), 'line' => $line = $this->reach(intdiv($package * (int) $this->settings->get('boosts.featured-from') + 99, 100), $mine['raise'], $mine['paid'], $package, $share),
            'first' => $line === null ? null : (int) $this->reach(intdiv($package * ($top + 1) + 9_999, 10_000), $mine['raise'], $mine['paid'], $package, $share), 'featured' => $this->isFeatured($mine['paid'], $package), 'share' => $share, 'top' => intdiv($top, 100), 'others' => count($near),
        ];
    }

    /** The whole raise in dollars, together with the ones before, that costs at least this much. Null when nothing can be counted. */
    private function reach(int $cents, int $raised, int $paid, int $package, ?int $share): ?int
    {
        if ($package < 1 || $share === null) {
            return null;
        }

        // Whole dollars, rounded up, and what was paid before counts too.
        $dollars = intdiv($cents - $paid + 99, 100);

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
            $quote['basic'] => 'This home has the Basic package. It goes up to a normal package first.',
            $quote['share'] === null => 'The SNB is off now, so it cannot be raised.',
            $raise < $quote['least'] => "The smallest raise is \${$quote['least']}.", default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['raise' => $problem]);
        }

        return $this->till->raise($user, $role, $home->id, 'SNB up by $'.number_format($raise).", {$home->card['address']}", self::price($raise, $quote['share']), $raise, $quote['base'], "/boosts?home={$home->id}");
    }

    /**
     * Every home with a raise, the highest percent of its package first, so $180 on $600 counts as much as $300 on $1,000, and $100
     * stands above homes that raised less or nothing. Featured homes come first by themselves, as they have the most (Wes, 2 January 2027). Two that are the same: the newer home first.
     *
     * @return list<int>
     */
    public function order(): array
    {
        $all = $this->of(array_map(intval(...), array_values(Boost::live()->whereNotNull('raise')->distinct()->orderByDesc('listing_id')->limit(5000)->pluck('listing_id')->all())));
        $ids = array_keys($all);
        usort($ids, fn (int $a, int $b): int => [self::percent($all[$b]), $b] <=> [self::percent($all[$a]), $a]);

        return $ids;
    }

    /**
     * What was paid on top, in ten-thousandths of a percent of the package. Without a package price nothing can be compared, so that home stands under the others with a raise.
     *
     * @param  array{raise: int, base: int|null, paid: int, package: int}  $one
     */
    private static function percent(array $one): int
    {
        return $one['package'] < 1 ? 0 : intdiv($one['paid'] * 1_000_000, $one['package']);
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
        return $package > 0 && $paid * 100 >= $package * (int) $this->settings->get('boosts.featured-from');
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
