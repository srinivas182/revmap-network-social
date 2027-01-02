<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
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
 * The rule of Wes (2 January 2027): a raise of 30% or more of the SNB makes a home Featured, with three more photos, and only
 * those stand on top, the highest raise first. A smaller raise, from $25, makes it Boosted: it keeps its place by date, and
 * people find it with "Boosted" in the order. Both stay until the home is sold or withdrawn.
 */
final readonly class Raises implements BoostPrice
{
    /** The share is asked for with a big sum, so rounding does not matter. */
    private const PROBE = 100_000_000;

    public function __construct(private Settings $settings, private BonusPlan $plan, private Till $till, private Features $features) {}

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
     * @return array{least: int, percent: int, days: int, base: int, raised: int, featured: bool, share: int|null, top: int, others: int}
     */
    public function quote(PublicHome $home): array
    {
        $mine = $this->of([$home->id])[$home->id] ?? ['raise' => 0, 'base' => null];
        $near = Boost::live()->whereNotNull('raise')->where('postcode', $home->postcode)->where('listing_id', '<>', $home->id)->toBase()->selectRaw('listing_id, sum(raise) as total')->groupBy('listing_id')->pluck('total');
        // The whole SNB, and never less than what the card says already.
        $base = $mine['base'] ?? max(intdiv($this->plan->whole($home->id), 100), (int) ($home->card['bonus'] ?? 0));

        return [
            'least' => (int) $this->settings->get('boosts.least'), 'percent' => (int) $this->settings->get('boosts.featured-from'), 'days' => (int) $this->settings->get('boosts.days'),
            'base' => $base, 'raised' => $mine['raise'], 'featured' => $this->isFeatured($mine['raise'], $base), 'share' => $this->share($home), 'top' => (int) $near->max(), 'others' => $near->count(),
        ];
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
        return array_keys(array_filter($this->of($ids), fn (array $one): bool => $this->isFeatured($one['raise'], (int) $one['base'])));
    }

    private function isFeatured(int $raise, int $base): bool
    {
        // Without an SNB at the start there is nothing to count a percentage from.
        return $base > 0 && $raise * 100 >= $base * (int) $this->settings->get('boosts.featured-from');
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{raise: int, base: int|null}>
     */
    private function of(array $ids): array
    {
        return $ids === [] ? [] : Boost::live()->whereNotNull('raise')->whereIn('listing_id', $ids)->orderBy('id')->get(['id', 'listing_id', 'raise', 'base'])->groupBy('listing_id')->map(fn (Collection $some): array => ['raise' => (int) $some->sum('raise'), 'base' => $some->first()?->base])->all();
    }

    /** Of 100,000,000 cents that an agent pays, how many go to the people who share. */
    private function share(PublicHome $home): ?int
    {
        $found = $this->plan->raise(self::PROBE - (int) round(self::PROBE / 11), self::PROBE, "{$home->state} {$home->postcode}", true, $home->id);

        return $found === null || $found < 1 ? null : $found;
    }
}
