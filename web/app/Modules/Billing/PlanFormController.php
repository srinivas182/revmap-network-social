<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Rule as PlanRule;
use App\Modules\Listings\Contracts\Kind as HomeKind;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: an Early Access plan or an offer plan on one page: what it is, what it costs, until when, and who earns from it. */
final class PlanFormController
{
    /** The levels of the old admin. SRE keeps the admin fee, and the rest of the price is for the network. */
    private const USUAL = ['payout' => 10_000, 'admin' => 8000, 'levels' => [6500, 1200, 800, 600, 500, 400]];

    private const ZONE = 'Australia/Melbourne';

    private const EARLY = [['title' => 'Monthly', 'months' => 1, 'days' => 30], ['title' => 'Quarterly', 'months' => 3, 'days' => 91], ['title' => 'Half-yearly', 'months' => 6, 'days' => 182], ['title' => 'Annual', 'months' => 12, 'days' => 365]];

    public function add(string $kind): Response
    {
        return $this->page(Kind::from($kind), null);
    }

    public function show(int $id): Response
    {
        $product = $this->find($id);

        return $this->page($product->kind, $product);
    }

    public function store(#[CurrentUser] User $user, Request $request, Audit $audit, string $kind): RedirectResponse
    {
        return $this->save(new Product(['kind' => Kind::from($kind), 'position' => 10 + (int) Product::query()->max('position')]), $user, $request, $audit);
    }

    public function update(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        return $this->save($this->find($id), $user, $request, $audit);
    }

    /** The usual Early Access plans under each other, each with its own fields and its own button. */
    public function early(): Response
    {
        $all = Product::query()->with('prices')->where('kind', Kind::Early->value)->orderByDesc('is_on')->orderBy('position')->orderBy('id')->get();
        $sections = array_map(function (array $one) use ($all): array {
            $plan = $all->first(fn (Product $it): bool => abs($it->rules()->days - $one['days']) <= 1);

            return [...$one, 'plan' => $plan === null ? null : $this->told($plan)];
        }, self::EARLY);

        return Inertia::render('billing/early-plans', ['today' => Product::today()->toDateString(), 'sections' => $sections, 'all' => $all->count()]);
    }

    private function find(int $id): Product
    {
        return Product::query()->with('prices')->whereIn('kind', [Kind::Early->value, Kind::Offers->value])->findOrFail($id);
    }

    private function page(Kind $kind, ?Product $product): Response
    {
        $rule = $product?->rules();
        $split = $rule === null ? self::USUAL : ($rule->split ?? ['payout' => 0] + self::USUAL);
        // A plan from before had a payout and a fee. Together they are one fee, so opening and saving changes no money.
        $fee = 10_000 - (int) round(($split['payout'] ?? 0) * (10_000 - $split['admin']) / 10_000);
        $percent = fn (int $one): string => rtrim(rtrim(number_format($one / 100, 2, '.', ''), '0'), '.');

        return Inertia::render('billing/plan-form', [
            'kind' => $kind->value, 'kinds' => array_map(fn (HomeKind $one): array => ['value' => $one->value, 'label' => $one->label(), 'types' => $one->categories()], HomeKind::cases()), 'today' => Product::today()->toDateString(),
            'plan' => $product === null ? null : $this->told($product),
            'split' => ['admin' => $percent($fee), 'levels' => array_map($percent, $split['levels'])],
        ]);
    }

    /** @return array<string, mixed> */
    private function told(Product $product): array
    {
        $rule = $product->rules();
        $rises = $product->rises();
        $now = $product->price()?->forPostcode();

        return [
            'id' => $product->id, 'name' => $product->name, 'summary' => $product->summary, 'points' => implode("\n", $product->points), 'on' => $product->is_on, 'days' => $rule->days, 'kinds' => $rule->kinds, 'types' => $rule->types,
            'until' => $rule->until === null ? null : CarbonImmutable::parse($rule->until)->setTimezone(self::ZONE)->format('Y-m-d\TH:i'),
            // While a founding price runs, the usual price is the one that comes after it.
            'price' => $rises === null ? ($now === null ? null : $now / 100) : (int) $rises->forPostcode() / 100, 'founding' => $rises === null || $now === null ? null : $now / 100, 'foundingUntil' => $rises?->starts_on->subDay()->toDateString(),
        ];
    }

    private function save(Product $product, User $user, Request $request, Audit $audit): RedirectResponse
    {
        $input = $this->input($request, $product);
        $isOffers = $product->kind === Kind::Offers;
        $before = $product->exists ? $product->only(['name', 'summary', 'points', 'rule', 'is_on']) : null;
        $old = $product->exists ? $product->rules() : new PlanRule;
        $share = fn (mixed $one): int => (int) round((float) $one * 100);
        $cents = $share($input['price']);
        $founding = isset($input['founding']) ? $share($input['founding']) : null;
        $rule = new PlanRule(first: 100, days: (int) $input['days'], kinds: $isOffers ? array_values($input['kinds'] ?? []) : [], credits: $old->credits,
            split: $isOffers ? ['admin' => $share($input['admin']), 'levels' => array_map($share, array_values($input['levels'])), 'social' => 10_000, 'raise' => 0, 'payout' => 10_000] : null,
            types: $isOffers ? array_values($input['types'] ?? []) : [], until: $isOffers && isset($input['until']) ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $input['until'], self::ZONE)?->utc()->toIso8601String() : null);

        DB::transaction(function () use ($product, $input, $rule, $cents, $founding, $user, $audit, $before): void {
            $points = array_slice(array_values(array_filter(array_map(trim(...), preg_split('/\R/', (string) ($input['points'] ?? '')) ?: []))), 0, 8);
            $product->fill(['name' => $input['name'], 'summary' => $input['summary'] ?? null, 'points' => $points, 'rule' => $rule->toArray(), 'is_on' => (bool) $input['on']])->save();
            $product->load('prices');
            $rises = $product->rises();
            $isSame = $product->price() !== null && $product->price()->forPostcode() === ($founding ?? $cents) && ($founding === null ? $rises === null : $rises !== null && $rises->forPostcode() === $cents && $rises->starts_on->subDay()->toDateString() === $input['founding_until']);

            // Only a new price is kept as one, so the history of prices stays short and true.
            if (! $isSame) {
                $today = Product::today();
                $product->prices()->where('starts_on', '>=', $today->toDateString())->delete();
                $product->prices()->create(['starts_on' => $today->toDateString(), 'rows' => [['amount' => $founding ?? $cents]], 'user_id' => $user->id]);
                $founding === null || $product->prices()->create(['starts_on' => CarbonImmutable::parse($input['founding_until'])->addDay()->toDateString(), 'rows' => [['amount' => $cents]], 'user_id' => $user->id]);
                $audit->record('package.priced', "package:{$product->id}", after: ['name' => $product->name, 'price' => $cents, 'founding' => $founding]);
            }

            $audit->record($before === null ? 'package.added' : 'package.changed', "package:{$product->id}", $before, $product->only(['name', 'summary', 'points', 'rule', 'is_on']));
        });

        return redirect($request->boolean('here') && $product->kind === Kind::Early ? '/admin/packages/plan/early' : "/admin/packages?show={$product->kind->value}")->with('message', $before === null ? "{$product->name} is added.".($product->is_on ? ' People can buy it now.' : '') : 'Saved. People who paid already keep what they had.');
    }

    /** @return array<string, mixed> */
    private function input(Request $request, Product $product): array
    {
        $isOffers = $product->kind === Kind::Offers;
        $percent = [Rule::requiredIf($isOffers), 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'];
        $types = array_merge(...array_map(fn (HomeKind $one): array => $one->categories(), HomeKind::cases()));
        $input = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('products', 'name')->where('kind', $product->kind->value)->ignore($product->id)], 'summary' => ['nullable', 'string', 'max:160'], 'points' => ['nullable', 'string', 'max:1000'],
            'days' => ['required', 'integer', 'min:1', 'max:365'], 'on' => ['required', 'boolean'], 'price' => ['required', 'numeric', $isOffers ? 'min:0' : 'min:0.5', 'max:100000', 'decimal:0,2'],
            'founding' => ['nullable', 'required_with:founding_until', 'numeric', 'min:0.5', 'lt:price', 'decimal:0,2'], 'founding_until' => ['nullable', 'required_with:founding', 'date_format:Y-m-d', 'after_or_equal:'.Product::today()->toDateString()],
            'until' => ['nullable', 'date_format:Y-m-d\TH:i', fn (string $key, mixed $value, callable $fail) => $isOffers && CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $value, self::ZONE)?->isPast() ? $fail('Choose a day and time still to come.') : null],
            'kinds' => ['array'], 'kinds.*' => [Rule::enum(HomeKind::class)], 'types' => ['array', 'max:40'], 'types.*' => [Rule::in($types)],
            'admin' => $percent, 'levels' => [Rule::requiredIf($isOffers), 'array', 'size:6'], 'levels.*' => $percent,
        ], [
            'required' => 'Please fill this in.', 'numeric' => 'Write a number.', 'integer' => 'Write a whole number.', 'decimal' => 'At most 2 numbers after the point.', 'min' => 'This is too low.', 'max' => 'This is too high.', 'name.max' => 'At most 60 letters.', 'name.unique' => 'There is a plan with this name already.',
            'founding.lt' => 'It must be lower than the standard price.', 'founding.required_with' => 'Write the founding price too, or empty the day.', 'founding_until.required_with' => 'Choose the last day of the founding price.', 'founding_until.after_or_equal' => 'This day is over.',
        ]);
        $levels = array_map(floatval(...), array_values($input['levels'] ?? []));

        if ($isOffers && round(array_sum($levels), 2) > 100) {
            throw ValidationException::withMessages(['levels' => 'Together they are '.round(array_sum($levels), 2).'%. More than 100% cannot be divided.']);
        }

        foreach ($isOffers ? $levels : [] as $at => $one) {
            if ($one > 0 && $at > 0 && $levels[$at - 1] <= 0) {
                throw ValidationException::withMessages(["levels.{$at}" => 'Give the level before this one a part first.']);
            }
        }

        return $input;
    }
}
