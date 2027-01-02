<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Listings\Contracts\AgentHomes;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Platform\Audit\Audit;
use App\Platform\Audit\AuditEntry;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Settings\Settings;

/** The usual packages with made-up prices, all on. Prices that Admin has set already stay. */
final class BillingSamples implements AddsSamples, ProvidesSamples
{
    public function __construct(private readonly AdminPackagesController $packages, private readonly Audit $audit, private readonly Settings $settings, private readonly Features $features) {}

    public function order(): int
    {
        return 50;
    }

    private const FIRST_LIST = "500000 700\n1000000 1200\n2000000 1900\n5000000 2900";

    private const OFFER_PLANS = [['Make an Offer, residential', 'residential', 10_000], ['Make an Offer, commercial', 'commercial', 25_000], ['Make an Offer, rural', 'rural', 29_500]];

    public function samples(Cast $cast): void
    {
        Product::query()->where('kind', Kind::Listing->value)->exists() || $this->packages->starter($this->audit);
        Product::query()->where('kind', Kind::Advert->value)->exists() || $this->packages->spots($this->audit);
        $this->add();

        foreach (Product::query()->whereDoesntHave('prices')->get() as $product) {
            $table = match ($product->kind) {
                Kind::Listing => $product->rules()->campaign === Campaign::ExtendedRent ? "500 150\n1000 250\n3000 350" : self::FIRST_LIST,
                Kind::Credits => match ($product->rules()->credits) {
                    50 => '19', 200 => '59', default => '129',
                },
                Kind::Advert => '90',
                default => '49',
            };
            $product->prices()->create(['starts_on' => today()->subDay()->toDateString(), 'rows' => PriceTable::read($table, $product)]);
            $product->update(['is_on' => true]);
        }

        // Its price follows the normal package, so it has one from the start.
        Product::query()->where('kind', Kind::Listing->value)->where('rule->campaign', Campaign::Basic->value)->update(['is_on' => true]);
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

        // Sold or withdrawn in the first 30 days: the rest is owed too, as on the old site (Hitesh, 30 December 2026). Only once.
        if (! AuditEntry::query()->where('action', 'package.extended-rest')->exists()) {
            foreach (Product::query()->where('kind', Kind::Listing->value)->get()->filter(fn (Product $one): bool => $one->rules()->campaign === Campaign::ExtendedSale) as $package) {
                $package->update(['rule' => [...$package->rule, 'endsFree' => false], 'summary' => $package->summary === 'Half now, the rest only when it counts.' ? 'Half now, half after 30 days.' : $package->summary, 'points' => array_map(fn (string $one): string => $one === 'Withdrawn in the first 30 days: nothing more to pay' ? 'The second half after 30 days, or when it is sold or withdrawn before' : $one, $package->points)]);
            }

            // The old admin has 25 days here too.
            foreach (Product::query()->where('kind', Kind::Listing->value)->get()->filter(fn (Product $one): bool => $one->rules()->campaign === Campaign::Accelerated && $one->rules()->days === 20) as $package) {
                $package->update(['rule' => [...$package->rule, 'days' => 25]]);
            }

            $this->audit->record('package.extended-rest', 'products', after: ['endsFree' => false]);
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

        // Prices for the test only. HQ sets the real ones under Boost and Featured.
        if (! Product::query()->where('kind', Kind::Boost->value)->exists()) {
            foreach ([5500, 11_000, 22_000] as $at => $cents) {
                $this->sell(Product::query()->create(['kind' => Kind::Boost, 'name' => 'Boost $'.intdiv($cents, 100), 'position' => 240 + $at, 'rule' => (new Rule(days: 14))->toArray()]), $cents);
            }
        }

        $this->adverts();
        $this->stayAdverts();
        $this->priceList();
        $this->founding();
        $this->lender();
        $this->basicHome();
    }

    /** The six spots come with a price but Off, so no tester could buy an advert. Only once: what HQ turns off later stays off. */
    private function adverts(): void
    {
        $spots = Product::query()->where('kind', Kind::Advert->value);

        if (! $spots->exists() || AuditEntry::query()->where('action', 'package.adverts-on')->exists()) {
            return;
        }

        $spots->whereRaw("(rule->>'spot')::int < 10")->whereHas('prices')->get()->each(fn (Product $one) => $one->update(['is_on' => true]));
        $this->audit->record('package.adverts-on', 'products');
    }

    /** The same for the six spots on stays, which came later. */
    private function stayAdverts(): void
    {
        $spots = Product::query()->where('kind', Kind::Advert->value)->whereRaw("(rule->>'spot')::int > 10");

        if (! (clone $spots)->exists() || AuditEntry::query()->where('action', 'package.stay-adverts-on')->exists()) {
            return;
        }

        $spots->whereHas('prices')->get()->each(fn (Product $one) => $one->update(['is_on' => true]));
        $this->audit->record('package.stay-adverts-on', 'products');
    }

    /** The package price list of Wes (13 November 2026), and his offer plans, in place of the first examples. Only once, and never over a price that HQ typed. */
    private function priceList(): void
    {
        if (AuditEntry::query()->where('action', 'package.price-list')->exists()) {
            return;
        }

        foreach (Product::query()->with('prices')->where('kind', Kind::Listing->value)->get()->filter(fn (Product $one): bool => $one->rules()->campaign?->isRental() === false) as $package) {
            if ($package->prices->count() === 1 && $package->prices->first()?->user_id === null && $package->prices->first()?->rows === PriceTable::read(self::FIRST_LIST, $package)) {
                $package->prices()->create(['starts_on' => Product::today()->toDateString(), 'rows' => PriceTable::read(self::list(), $package)]);
            }
        }

        foreach (self::OFFER_PLANS as $at => [$name, $kind, $cents]) {
            Product::query()->where(['kind' => Kind::Offers->value, 'name' => $name])->exists() || $this->sell(Product::query()->create(['kind' => Kind::Offers, 'name' => $name, 'position' => 230 + $at, 'rule' => (new Rule(days: 365, kinds: [$kind]))->toArray()]), $cents);
        }

        $this->audit->record('package.price-list', 'products', after: ['until' => 3_000_000]);
    }

    /** $600 up to $300,000, then $50 for each $50,000 more, and so on. The last row is for $3,000,000. */
    private static function list(): string
    {
        $rows = [];

        for ($price = 300_000; $price <= 1_000_000; $price += 50_000) {
            $rows[] = $price.' '.(600 + intdiv($price - 300_000, 1000));
        }

        for ($price = 1_100_000; $price <= 2_000_000; $price += 100_000) {
            $rows[] = $price.' '.(1300 + intdiv($price - 1_000_000, 100_000) * 70);
        }

        for ($price = 2_100_000; $price <= 3_000_000; $price += 100_000) {
            $rows[] = $price.' '.(2000 + intdiv($price - 2_000_000, 100_000) * 50);
        }

        return implode("\n", $rows);
    }

    /** The founding price of a year is $79 for the first three months, then $119 (Wes, 30 December 2026). A price that HQ typed stays. */
    private function founding(): void
    {
        $year = Product::query()->with('prices')->where(['kind' => Kind::Early->value, 'is_on' => true])->get()->first(fn (Product $one): bool => $one->rules()->days === 365);

        if ($year !== null && $year->prices->count() === 1 && $year->prices->first()?->user_id === null && $year->price()?->forPostcode() === 11_900) {
            $year->prices()->create(['starts_on' => Product::today()->toDateString(), 'rows' => [['amount' => 7900]]]);
            $year->prices()->create(['starts_on' => Product::today()->addMonthsNoOverflow(3)->toDateString(), 'rows' => [['amount' => 11_900]]]);
        }
    }

    /** One home of the sample agent has a Basic package, so testers see the small card, the plain page and the upgrade. Only once. */
    private function basicHome(): void
    {
        $agent = User::query()->where('email', 'agent@sample.test')->first();
        $product = Product::query()->with('prices')->where('kind', Kind::Listing->value)->get()->first(fn (Product $one): bool => $one->rules()->campaign === Campaign::Basic && $one->is_on);

        if ($agent === null || $product === null || AuditEntry::query()->where('action', 'package.basic-home')->exists()) {
            return;
        }

        // The home that was made for it comes first.
        $homes = collect(app(AgentHomes::class)->of($agent->id, false))->sortByDesc(fn (array $one): bool => str_contains($one['address'], 'Basic Check Road'));

        foreach ($homes as $home) {
            $value = app(HomesToPublish::class)->value($home['id']);
            $fee = $value === null ? null : $product->price()?->forHome($value, Campaign::Basic);

            if ($fee === null || FeePlan::query()->where('listing_id', $home['id'])->exists()) {
                continue;
            }

            $payer = Payer::query()->firstOrCreate(['user_id' => $agent->id], ['name' => $agent->name, 'email' => $agent->email]);
            $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $agent->id, 'kind' => Kind::Listing, 'status' => 'cart', 'total' => $fee, 'gst' => intdiv($fee + 5, 11)]);
            $bill->lines()->create(['product_id' => $product->id, 'subject_id' => $home['id'], 'words' => mb_substr("Basic, a sample: {$home['address']}", 0, 250), 'amount' => $fee, 'full_amount' => $fee, 'rule' => [...$product->rules()->toArray(), 'most' => $fee]]);
            app(Book::class)->settle($bill->id, null);
            $this->audit->record('package.basic-home', "listing:{$home['id']}");

            return;
        }
    }

    /** A made-up lender, so testers can try both answers before the real one is connected. */
    private function lender(): void
    {
        // The first made-up lender was a page of somebody else, which shows other words in each country.
        if ($this->settings->get('billing.lender-link') === 'https://example.com/test-lender') {
            $this->settings->set('billing.lender-link', url('/billing/test-lender'), 'Test server');
        }

        if (! $this->features->isTouched('billing.settlement') && blank($this->settings->get('billing.lender-link'))) {
            $this->settings->set('billing.lender-name', 'Property.Credit (test)', 'Test server');
            $this->settings->set('billing.lender-link', url('/billing/test-lender'), 'Test server');
            $this->features->change('billing.settlement', Audience::Everyone, 'Test server');
        }
    }

    private function sell(Product $plan, int $cents): void
    {
        $plan->prices()->create(['starts_on' => today()->subDay()->toDateString(), 'rows' => [['amount' => $cents]]]);
        $plan->update(['is_on' => true]);
    }
}
