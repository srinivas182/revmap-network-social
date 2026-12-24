<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Rule as PackageRule;
use App\Modules\Listings\Contracts\Kind as HomeKind;
use App\Platform\Audit\Audit;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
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
    public function index(Features $features): Response
    {
        $sold = BillLine::query()->join('bills', 'bills.id', '=', 'bill_id')->where('bills.status', 'paid')->whereNotNull('full_amount')->where('paid_at', '>=', now()->subDays(30))->selectRaw('product_id, count(*) as total')->groupBy('product_id')->pluck('total', 'product_id');

        return Inertia::render('billing/admin-packages', [
            'campaigns' => array_map(fn (Campaign $one): array => ['value' => $one->value, 'label' => $one->label(), 'rental' => $one->isRental(), 'byDay' => $one->byDay()], Campaign::cases()),
            'kinds' => array_map(fn (HomeKind $one): array => ['value' => $one->value, 'label' => $one->label()], HomeKind::cases()),
            'codesOn' => $features->audience('billing.codes') !== Audience::Off,
            'codes' => Coupon::query()->latest('id')->limit(50)->get()->map(fn (Coupon $one): array => ['id' => $one->id, 'code' => $one->code, 'percent' => $one->percent, 'amount' => $one->amount, 'product' => $one->product_id, 'ends' => $one->ends_on?->toDateString(), 'most' => $one->most, 'used' => $one->used(), 'on' => $one->is_on && $one->problem() === null]),
            'products' => Product::query()->with('prices')->orderBy('kind')->orderBy('position')->orderBy('id')->get()->map(fn (Product $one): array => [
                'id' => $one->id, 'kind' => $one->kind->value, 'name' => $one->name, 'summary' => $one->summary, 'points' => $one->points, 'rule' => $one->rules()->toArray(), 'words' => $one->rules()->words(), 'on' => $one->is_on, 'sold' => (int) ($sold[$one->id] ?? 0),
                'now' => $one->price()?->id, 'prices' => $one->prices->take(6)->map(fn (Price $price): array => ['id' => $price->id, 'from' => $price->starts_on->toDateString(), 'rows' => $price->rows])->values(),
            ]),
        ]);
    }

    public function store(Request $request, Audit $audit): RedirectResponse
    {
        $input = $this->input($request);
        $kind = Kind::from($request->validate(['kind' => ['required', Rule::in(['listing', 'credits'])]])['kind']);
        $product = Product::query()->create([...$this->fields($kind, $input), 'kind' => $kind, 'position' => 10 + (int) Product::query()->max('position')]);
        $audit->record('package.added', "package:{$product->id}", after: ['name' => $product->name]);

        return back()->with('message', "{$product->name} is added. Set its price, then switch it on.");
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
        $input = $request->validate(['starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Product::today()->toDateString()], 'table' => ['required', 'string', 'max:20000']], ['starts_on.after_or_equal' => 'A price cannot start in the past.']);
        $rows = PriceTable::read($input['table'], $product);

        DB::transaction(function () use ($product, $input, $rows, $user, $audit): void {
            // The same day again replaces a price that has not been used yet.
            $product->prices()->where('starts_on', $input['starts_on'])->delete();
            $product->prices()->create(['starts_on' => $input['starts_on'], 'rows' => $rows, 'user_id' => $user->id]);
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
            'campaign' => ['nullable', Rule::enum(Campaign::class)], 'first' => ['nullable', 'integer', 'min:1', 'max:100'], 'days' => ['nullable', 'integer', 'min:1', 'max:365'], 'kinds' => ['nullable', 'array'], 'kinds.*' => [Rule::enum(HomeKind::class)], 'endsFree' => ['nullable', 'boolean'],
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

        if ($kind === Kind::Credits && (int) $input['credits'] < 1) {
            throw ValidationException::withMessages(['credits' => 'How many credits?']);
        }

        return [
            'name' => $input['name'], 'summary' => $input['summary'] ?? null, 'points' => array_slice(array_values(array_filter(array_map(trim(...), preg_split('/\R/', (string) ($input['points'] ?? '')) ?: []))), 0, 8),
            'rule' => (new PackageRule($campaign, $campaign === null ? 100 : (int) ($input['first'] ?? 50), $campaign?->byDay() ? (int) $input['days'] : 0, $campaign === null ? [] : array_values($input['kinds'] ?? []), (int) $input['credits'], endsFree: $campaign !== null && ! $campaign->isRental() && ($input['endsFree'] ?? false)))->toArray(),
        ];
    }
}
