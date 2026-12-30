<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Audit\Audit;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** The usual packages with made-up prices, all on. Prices that Admin has set already stay. */
final class BillingSamples implements AddsSamples, ProvidesSamples
{
    public function __construct(private readonly AdminPackagesController $packages, private readonly Audit $audit) {}

    public function order(): int
    {
        return 50;
    }

    public function samples(Cast $cast): void
    {
        Product::query()->where('kind', Kind::Listing->value)->exists() || $this->packages->starter($this->audit);
        Product::query()->where('kind', Kind::Advert->value)->exists() || $this->packages->spots($this->audit);
        $this->add();

        foreach (Product::query()->whereDoesntHave('prices')->get() as $product) {
            $table = match ($product->kind) {
                Kind::Listing => $product->rules()->campaign === Campaign::ExtendedRent ? "500 150\n1000 250\n3000 350" : "500000 700\n1000000 1200\n2000000 1900\n5000000 2900",
                Kind::Credits => match ($product->rules()->credits) {
                    50 => '19', 200 => '59', default => '129',
                },
                Kind::Advert => '90',
                default => '49',
            };
            $product->prices()->create(['starts_on' => today()->subDay()->toDateString(), 'rows' => PriceTable::read($table, $product)]);
            $product->update(['is_on' => true]);
        }
    }

    /** One free plan and one that costs money, so testers can try both ways. What HQ changed later stays as it is. */
    public function add(): void
    {
        // The words of the three steps (Wes, 30 December 2026).
        foreach (Product::query()->where('kind', Kind::Listing->value)->get() as $package) {
            $points = array_map(fn (string $one): string => $one === 'Early Access, then Coming soon, then live' ? 'Agents first, then paid members, then everyone' : $one, $package->points);
            $points === $package->points || $package->update(['points' => $points]);

            // Paid in full at the start, and unused days go back (Wes, 30 December 2026). What HQ changed later stays.
            if ($package->rules()->campaign?->byDay() && $package->rules()->first === 50 && ! isset($package->rule['open'])) {
                $package->update(['rule' => [...$package->rule, 'first' => 100, 'open' => 50], 'points' => array_values(array_unique(array_map(fn (string $one): string => in_array($one, ['Charged by the day, a little less each day', 'Stops the day the home is sold'], true) ? 'Sold sooner: the unused days go back to you' : $one, $package->points)))]);
            }
        }

        if (! Product::query()->where('kind', Kind::Offers->value)->exists()) {
            $this->packages->offers($this->audit);

            foreach (Product::query()->where('kind', Kind::Offers->value)->get() as $plan) {
                $this->sell($plan, $plan->rules()->days > 30 ? 7900 : 0);
            }
        }

        // The four memberships of Wes, for buyers and for people who share.
        if (! Product::query()->where(['kind' => Kind::Early->value, 'is_on' => true])->exists()) {
            foreach ([['Early Access, monthly', 30, 1995], ['Early Access, quarterly', 91, 4900], ['Early Access, half-yearly', 182, 7900], ['Early Access, annual', 365, 11_900]] as $at => [$name, $days, $cents]) {
                $this->sell(Product::query()->create(['kind' => Kind::Early, 'name' => $name, 'position' => 210 + $at, 'rule' => (new Rule(days: $days))->toArray()]), $cents);
            }
        }
    }

    private function sell(Product $plan, int $cents): void
    {
        $plan->prices()->create(['starts_on' => today()->subDay()->toDateString(), 'rows' => [['amount' => $cents]]]);
        $plan->update(['is_on' => true]);
    }
}
