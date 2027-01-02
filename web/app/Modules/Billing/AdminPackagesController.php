<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Rule as PackageRule;
use App\Modules\Listings\Contracts\Kind as HomeKind;
use App\Platform\Audit\Audit;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: the packages, credit packs and advert spots, and their prices. */
final class AdminPackagesController
{
    /** What people read about the Basic package. */
    public const BASIC = ['summary' => 'A small card, for less.', 'points' => ['Paid once, and it stays until it is sold', 'Its own page on the site', 'A small card, under the other homes', 'A smaller bonus for sharing (SNB)']];

    public function index(Features $features, Settings $settings): Response
    {
        $paid = BillLine::query()->join('bills', 'bills.id', '=', 'bill_id')->where('bills.status', 'paid')->where('paid_at', '>=', now()->subDays(30))->whereNotNull('product_id')->selectRaw('product_id, sum(bill_lines.amount) as total')->groupBy('product_id')->pluck('total', 'product_id');
        $sold = BillLine::query()->join('bills', 'bills.id', '=', 'bill_id')->where('bills.status', 'paid')->whereNotNull('full_amount')->where('paid_at', '>=', now()->subDays(30))->selectRaw('product_id, count(*) as total')->groupBy('product_id')->pluck('total', 'product_id');

        return Inertia::render('billing/admin-packages', [
            'campaigns' => array_map(fn (Campaign $one): array => ['value' => $one->value, 'label' => $one->label(), 'rental' => $one->isRental(), 'plain' => $one->isPlain(), 'byDay' => $one->byDay()], Campaign::cases()),
            'kinds' => array_map(fn (HomeKind $one): array => ['value' => $one->value, 'label' => $one->label()], HomeKind::cases()),
            'numbers' => ['homes' => self::numbers($settings, ['billing.account-fee' => '%', 'billing.back-days' => 'days']), 'seen' => $settings->get('boosts.by-snb') ? self::numbers($settings, ['boosts.least' => '$', 'boosts.featured-from' => '%', 'boosts.days' => 'days']) : []],
            'codesOn' => $features->audience('billing.codes') !== Audience::Off,
            'codes' => Coupon::query()->latest('id')->limit(50)->get()->map(fn (Coupon $one): array => ['id' => $one->id, 'code' => $one->code, 'percent' => $one->percent, 'amount' => $one->amount, 'product' => $one->product_id, 'ends' => $one->ends_on?->toDateString(), 'most' => $one->most, 'used' => $one->used(), 'on' => $one->is_on && $one->problem() === null]),
            'products' => Product::query()->with('prices')->whereRaw("not (kind = 'boost' and (rule->>'days')::int = 0)")->orderBy('kind')->orderBy('position')->orderBy('id')->get()->map(fn (Product $one): array => [
                'id' => $one->id, 'kind' => $one->kind->value, 'name' => $one->name, 'summary' => $one->summary, 'points' => $one->points, 'rule' => $one->rules()->toArray(), 'words' => $one->rules()->words(), 'on' => $one->is_on, 'sold' => (int) ($sold[$one->id] ?? 0), 'taken' => (int) ($paid[$one->id] ?? 0),
                'now' => $one->price()?->id, 'prices' => $one->prices->take(6)->map(fn (Price $price): array => ['id' => $price->id, 'from' => $price->starts_on->toDateString(), 'rows' => $price->rows])->values(),
            ]),
        ]);
    }

    /**
     * @param  array<string, string>  $keys  setting => unit
     * @return list<array{key: string, label: string, help: string, value: int, unit: string, normal: array{int, int}|null}>
     */
    private static function numbers(Settings $settings, array $keys): array
    {
        return array_map(function (string $key, string $unit) use ($settings): array {
            $one = $settings->definition($key);

            return ['key' => $key, 'label' => $one->label, 'help' => $one->help, 'value' => (int) $settings->real($key), 'unit' => $unit, 'normal' => $one->normal];
        }, array_keys($keys), $keys);
    }

    public function store(Request $request, Audit $audit): RedirectResponse
    {
        $input = $this->input($request);
        $kind = Kind::from($request->validate(['kind' => ['required', Rule::in(['listing', 'credits', 'boost', 'featured', 'early', 'offers'])]])['kind']);
        $product = Product::query()->create([...$this->fields($kind, $input), 'kind' => $kind, 'position' => 10 + (int) Product::query()->max('position')]);
        $audit->record('package.added', "package:{$product->id}", after: ['name' => $product->name]);

        return back()->with('message', "{$product->name} is added. Set its price, then switch it on.");
    }

    /** The packages with their usual rules. No price is guessed, so none can be sold before Admin sets it. */
    public function starter(Audit $audit): RedirectResponse
    {
        abort_if(Product::query()->where('kind', Kind::Listing->value)->exists(), 409, 'The packages are there already.');
        $words = [
            [Campaign::ExtendedSale, 'Half now, half after 30 days.', ['Stays on the site until it is sold', 'The second half after 30 days, or when it is sold or withdrawn before'], 0, false],
            [Campaign::Accelerated, 'For a fast sale. Sell sooner, pay less.', ['Paid once, counted by the day', 'Sold sooner: the unused days go back to you'], 25, false],
            [Campaign::PhasedRelease, 'Early Access first, then everyone.', ['Agents first, then paid members, then everyone', 'Sold sooner: the unused days go back to you'], 25, false],
            [Campaign::Basic, self::BASIC['summary'], self::BASIC['points'], 0, false],
            [Campaign::ExtendedRent, 'One fee for a home to rent.', ['Paid once', 'Stays until it is let'], 0, false],
        ];

        DB::transaction(function () use ($words, $audit): void {
            foreach ($words as $at => [$campaign, $summary, $points, $days, $endsFree]) {
                $package = Product::query()->create(['kind' => Kind::Listing, 'name' => $campaign->label(), 'summary' => $summary, 'points' => $points, 'position' => ($at + 1) * 10, 'rule' => (new PackageRule($campaign, $campaign->isRental() || $campaign->isPlain() || $campaign->byDay() ? 100 : 50, $days, endsFree: $endsFree, split: $campaign->isPlain() ? Campaign::SPLIT : null))->toArray()]);
                // Not a guess: it follows the price of the normal package.
                $campaign->isPlain() && $package->prices()->create(['starts_on' => Product::today()->toDateString(), 'rows' => [['less' => Campaign::LESS]]]);
            }

            foreach ([50, 200, 500] as $at => $credits) {
                Product::query()->create(['kind' => Kind::Credits, 'name' => "{$credits} AI credits", 'position' => 50 + $at * 10, 'rule' => (new PackageRule(credits: $credits))->toArray()]);
            }

            $audit->record('packages.started', 'packages');
        });

        return back()->with('message', 'The packages are here. Set the price of each, then switch it on.');
    }

    /** One product for each place on the page of a home and of a stay. Each has its own price by postcode. */
    public function spots(Audit $audit): RedirectResponse
    {
        abort_if(Product::query()->where('kind', Kind::Advert->value)->exists(), 409, 'The advert spots are there already.');

        foreach ([1 => 'End of the page', 2 => 'Middle of the page', 3 => 'Right side, top', 4 => 'Right side, below', 5 => 'In the photo list', 6 => 'After the last photo', 11 => 'Stays, end of the page', 12 => 'Stays, under the photos', 13 => 'Stays, right side, top', 14 => 'Stays, right side, below', 15 => 'Stays, between homes in a search', 16 => 'Stays, after the last room'] as $spot => $name) {
            $product = Product::query()->create(['kind' => Kind::Advert, 'name' => $name, 'position' => 100 + $spot, 'rule' => (new PackageRule(days: 30, spot: $spot))->toArray()]);
            $product->prices()->create(['starts_on' => Product::today()->toDateString(), 'rows' => [['amount' => $spot % 10 > 4 ? 6000 : 9000]]]);
        }

        $audit->record('adverts.started', 'packages');

        return back()->with('message', 'The spots for homes and for stays are here, with a usual price. Look at each price, then switch it on.');
    }

    /** The usual ways to be seen first. No price is guessed, so none can be sold before Admin sets it. */
    public function seen(Audit $audit): RedirectResponse
    {
        abort_if(Product::query()->whereIn('kind', [Kind::Boost->value, Kind::Featured->value, Kind::Early->value])->exists(), 409, 'They are there already.');

        foreach ([[Kind::Boost, 'Boost, 14 days', 14], [Kind::Boost, 'Boost, 30 days', 30], [Kind::Featured, 'Featured, 7 days', 7], [Kind::Early, 'Early Access, 1 month', 30], [Kind::Early, 'Early Access, 3 months', 90]] as $at => [$kind, $name, $days]) {
            Product::query()->create(['kind' => $kind, 'name' => $name, 'position' => 200 + $at, 'rule' => (new PackageRule(days: $days))->toArray()]);
        }

        $audit->record('seen-first.started', 'packages');

        return back()->with('message', 'They are here. Set the price of each, then switch it on.');
    }

    /** The usual plans for taking offers on a home. Without one on sale, taking offers is free. */
    public function offers(Audit $audit): RedirectResponse
    {
        abort_if(Product::query()->where('kind', Kind::Offers->value)->exists(), 409, 'They are there already.');

        foreach ([['Offers for 30 days', 'For one round of offers.', ['Countdown and rules for every buyer', 'Offers side by side', 'A record that cannot be changed'], 30], ['Offers until it is sold', 'As many rounds as you need, for a year.', ['Everything in the first plan', 'Start again when a buyer falls through'], 365]] as $at => [$name, $summary, $points, $days]) {
            Product::query()->create(['kind' => Kind::Offers, 'name' => $name, 'summary' => $summary, 'points' => $points, 'position' => 300 + $at, 'rule' => (new PackageRule(days: $days))->toArray()]);
        }

        $audit->record('offer-plans.started', 'packages');

        return back()->with('message', 'The plans are here. Set a price for each, 0 is free, then switch it on.');
    }

    public function update(Request $request, Audit $audit, int $id): RedirectResponse
    {
        $product = Product::query()->findOrFail($id);
        $before = $product->only(['name', 'summary', 'points', 'rule']);
        $product->update($this->fields($product->kind, $this->input($request)));
        $audit->record('package.changed', "package:{$id}", $before, $product->only(['name', 'summary', 'points', 'rule']));

        return back()->with('message', 'Saved. Homes already sold keep the old rules.');
    }

    public function switch(Request $request, Audit $audit, int $id): RedirectResponse
    {
        $product = Product::query()->with('prices')->findOrFail($id);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];

        if ($on && $product->price() === null) {
            throw ValidationException::withMessages(['on' => 'Set a price that starts today or earlier first.']);
        }

        $product->update(['is_on' => $on]);
        $audit->record('package.switched', "package:{$id}", after: ['name' => $product->name, 'on' => $on]);

        return back()->with('message', $on ? "{$product->name} is on sale." : "{$product->name} is not on sale any more. Homes that have it keep it.");
    }

    public function price(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $product = Product::query()->findOrFail($id);
        abort_if($product->rules()->campaign?->isPlain() === true, 409, 'Basic follows the normal package. Change the percent under Edit.');
        $input = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Product::today()->toDateString()], 'table' => ['required', 'string', 'max:20000'],
            'founding' => ['nullable', 'required_with:until', 'numeric', 'min:0.5', 'max:100000'], 'until' => ['nullable', 'required_with:founding', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], ['starts_on.after_or_equal' => 'A price cannot start in the past.', 'founding.required_with' => 'Write the founding price too, or empty the day.', 'until.required_with' => 'Choose the last day of the founding price.', 'until.after_or_equal' => 'This day is before the start.']);
        $rows = PriceTable::read($input['table'], $product);
        $founding = isset($input['founding']) && $product->kind === Kind::Early ? (int) round((float) $input['founding'] * 100) : null;

        if ($founding !== null && $founding >= (int) ($rows[0]['amount'] ?? 0)) {
            throw ValidationException::withMessages(['founding' => 'It must be lower than the usual price.']);
        }

        DB::transaction(function () use ($product, $input, $rows, $founding, $user, $audit): void {
            // The same day again replaces a price that has not been used yet.
            $product->prices()->where('starts_on', $input['starts_on'])->delete();
            $product->prices()->create(['starts_on' => $input['starts_on'], 'rows' => $founding === null ? $rows : [['amount' => $founding]], 'user_id' => $user->id]);

            if ($founding !== null) {
                // The usual price comes by itself. Prices that were planned in between would undo this one.
                $after = CarbonImmutable::parse($input['until'])->addDay()->toDateString();
                $product->prices()->where('starts_on', '>', $input['starts_on'])->where('starts_on', '<=', $after)->delete();
                $product->prices()->create(['starts_on' => $after, 'rows' => $rows, 'user_id' => $user->id]);
            }
            $audit->record('package.priced', "package:{$product->id}", after: ['name' => $product->name, 'from' => $input['starts_on'], 'rows' => count($rows)]);
        });

        return back()->with('message', $input['starts_on'] === Product::today()->toDateString() ? 'The new price counts from now.' : 'The new price is planned.');
    }

    public function addCode(Request $request, Audit $audit): RedirectResponse
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'min:4', 'max:30', 'regex:/^[A-Z0-9-]+$/i'], 'way' => ['required', Rule::in(['percent', 'amount'])], 'value' => ['required', 'integer', 'min:1', $request->input('way') === 'percent' ? 'max:100' : 'max:10000'],
            'product' => ['nullable', 'integer', Rule::exists('products', 'id')], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'], 'most' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ], ['code.regex' => 'Letters, numbers and - only.']);
        $code = Str::upper($input['code']);

        if (Coupon::query()->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => 'This code is there already.']);
        }

        $coupon = Coupon::query()->create(['code' => $code, 'percent' => $input['way'] === 'percent' ? (int) $input['value'] : null, 'amount' => $input['way'] === 'amount' ? (int) $input['value'] * 100 : null, 'product_id' => $input['product'] ?? null, 'ends_on' => $input['ends_on'] ?? null, 'most' => $input['most'] ?? null]);
        $audit->record('code.added', "code:{$coupon->id}", after: $coupon->only(['code', 'percent', 'amount', 'most']));

        return back()->with('message', "{$code} is ready.");
    }

    public function endCode(Audit $audit, int $id): RedirectResponse
    {
        $coupon = Coupon::query()->findOrFail($id);
        $coupon->update(['is_on' => false]);
        $audit->record('code.ended', "code:{$id}", after: ['code' => $coupon->code]);

        return back()->with('message', "{$coupon->code} has ended.");
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'], 'summary' => ['nullable', 'string', 'max:160'], 'points' => ['nullable', 'string', 'max:1000'], 'credits' => ['required', 'integer', 'min:0', 'max:100000'],
            'campaign' => ['nullable', Rule::enum(Campaign::class)], 'first' => ['nullable', 'integer', 'min:1', 'max:100'], 'open' => ['nullable', 'integer', 'min:0', 'max:100'], 'days' => ['nullable', 'integer', 'min:1', 'max:365'], 'kinds' => ['nullable', 'array'], 'kinds.*' => [Rule::enum(HomeKind::class)], 'endsFree' => ['nullable', 'boolean'], 'gift' => ['nullable', 'integer', 'min:0', 'max:5000'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function fields(Kind $kind, array $input): array
    {
        $campaign = $kind === Kind::Listing ? Campaign::from($input['campaign'] ?? throw ValidationException::withMessages(['campaign' => 'Choose a package.'])) : null;

        if ($campaign?->byDay() && ! isset($input['days'])) {
            throw ValidationException::withMessages(['days' => 'Over how many days?']);
        }

        if ($kind->isForDays() && ! isset($input['days'])) {
            throw ValidationException::withMessages(['days' => 'For how many days?']);
        }

        if ($kind === Kind::Credits && (int) $input['credits'] < 1) {
            throw ValidationException::withMessages(['credits' => 'How many credits?']);
        }

        return [
            'name' => $input['name'], 'summary' => $input['summary'] ?? null, 'points' => array_slice(array_values(array_filter(array_map(trim(...), preg_split('/\R/', (string) ($input['points'] ?? '')) ?: []))), 0, 8),
            'rule' => (new PackageRule($campaign, $campaign === null ? 100 : (int) ($input['first'] ?? 50), $campaign?->byDay() || $kind->isForDays() ? (int) $input['days'] : 0, $campaign === null && $kind !== Kind::Offers ? [] : array_values($input['kinds'] ?? []), (int) $input['credits'], endsFree: $campaign !== null && ! $campaign->isRental() && ($input['endsFree'] ?? false), gift: $campaign !== null && isset($input['gift']) ? (int) $input['gift'] * 100 : null, open: (int) ($input['open'] ?? 50)))->toArray(),
        ];
    }
}
