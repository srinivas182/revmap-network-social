<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Rule as PackageRule;
use App\Modules\Listings\Contracts\Kind as HomeKind;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: the packages, credit packs and advert spots, and their prices. */
final class AdminPackagesController
{
    public function index(): Response
    {
        $sold = BillLine::query()->join('bills', 'bills.id', '=', 'bill_id')->where('bills.status', 'paid')->whereNotNull('full_amount')->where('paid_at', '>=', now()->subDays(30))->selectRaw('product_id, count(*) as total')->groupBy('product_id')->pluck('total', 'product_id');

        return Inertia::render('billing/admin-packages', [
            'campaigns' => array_map(fn (Campaign $one): array => ['value' => $one->value, 'label' => $one->label(), 'rental' => $one->isRental(), 'byDay' => $one->byDay()], Campaign::cases()),
            'kinds' => array_map(fn (HomeKind $one): array => ['value' => $one->value, 'label' => $one->label()], HomeKind::cases()),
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

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'], 'summary' => ['nullable', 'string', 'max:160'], 'points' => ['nullable', 'string', 'max:1000'], 'credits' => ['required', 'integer', 'min:0', 'max:100000'],
            'campaign' => ['nullable', Rule::enum(Campaign::class)], 'first' => ['nullable', 'integer', 'min:1', 'max:100'], 'days' => ['nullable', 'integer', 'min:1', 'max:365'], 'kinds' => ['nullable', 'array'], 'kinds.*' => [Rule::enum(HomeKind::class)],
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
            'rule' => (new PackageRule($campaign, $campaign === null ? 100 : (int) ($input['first'] ?? 50), $campaign?->byDay() ? (int) $input['days'] : 0, $campaign === null ? [] : array_values($input['kinds'] ?? []), (int) $input['credits']))->toArray(),
        ];
    }
}
