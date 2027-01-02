<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Rule as PackageRule;
use App\Modules\Listings\Contracts\Kind as HomeKind;
use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: a listing package on one page, as in the old admin: what it is, what it costs, and who earns from it. */
final class PackageFormController
{
    /** The percentages of the old admin, and of Wes (30 December 2026). */
    private const USUAL = ['admin' => 8000, 'levels' => [6500, 1200, 800, 600, 500, 400], 'social' => 2000, 'raise' => 5000];

    public function show(Settings $settings, ?int $id = null): Response
    {
        $product = $id === null ? null : Product::query()->with('prices')->where('kind', Kind::Listing->value)->findOrFail($id);
        $rule = $product?->rules();
        $price = $product?->price();
        $split = $rule->split ?? self::USUAL;
        $percent = fn (int $one): string => rtrim(rtrim(number_format($one / 100, 2, '.', ''), '0'), '.');

        return Inertia::render('billing/package-form', [
            'campaigns' => array_map(fn (Campaign $one): array => ['value' => $one->value, 'label' => $one->label(), 'rental' => $one->isRental(), 'byDay' => $one->byDay()], Campaign::cases()),
            'kinds' => array_map(fn (HomeKind $one): array => ['value' => $one->value, 'label' => $one->label()], HomeKind::cases()),
            'today' => Product::today()->toDateString(), 'own' => $rule?->split !== null, 'rentalBonus' => (bool) $settings->get('rewards.rental-homes'), 'rentalPayout' => (int) $settings->get('rewards.rental-payout'),
            'product' => $product === null ? null : [
                'id' => $product->id, 'name' => $product->name, 'summary' => $product->summary, 'points' => implode("\n", $product->points), 'on' => $product->is_on, 'for' => $rule->for, 'kinds' => $rule->kinds, 'campaign' => $rule->campaign?->value,
                'start' => $rule->byRate() ? $rule->open : $rule->first, 'days' => $rule->days, 'credits' => $rule->credits, 'gift' => $rule->gift === null ? null : $rule->gift / 100, 'endsFree' => $rule->endsFree,
                'from' => $price?->starts_on->toDateString(), 'rows' => $price->rows ?? [],
            ],
            'split' => ['admin' => $percent($split['admin']), 'levels' => array_map($percent, $split['levels']), 'social' => $percent($split['social']), 'raise' => $percent($split['raise'])],
        ]);
    }

    public function save(#[CurrentUser] User $user, Request $request, Audit $audit, ?int $id = null): RedirectResponse
    {
        $product = $id === null ? new Product(['kind' => Kind::Listing]) : Product::query()->with('prices')->where('kind', Kind::Listing->value)->findOrFail($id);
        $input = $this->input($request, $product->exists ? $product->rules() : null);
        $before = $id === null ? null : $product->only(['name', 'summary', 'points', 'rule']);
        $campaign = Campaign::from($input['campaign']);
        $isPercent = $input['way'] === 'percent';
        $rows = array_map(fn (array $row): array => $isPercent ? ['upto' => (int) $row['upto'], 'list' => (float) $row['intro'], 'social' => (float) $row['social']] : ['upto' => (int) $row['upto'], 'amount' => (int) round((float) $row['fee'] * 100)], $input['rows']);
        usort($rows, fn (array $a, array $b): int => $a['upto'] <=> $b['upto']);
        $share = fn (mixed $one): int => (int) round((float) $one * 100);
        // By the day: all is paid at the start, and the start fee is the part that never goes back.
        $isByDay = $campaign->byDay();
        $rule = new PackageRule($campaign, $isByDay || $campaign->isRental() ? 100 : (int) $input['start'], $isByDay ? (int) $input['days'] : 0, array_values($input['kinds'] ?? []), (int) $input['credits'],
            endsFree: ! $campaign->isRental() && (bool) $input['endsFree'], gift: isset($input['gift']) ? $share($input['gift']) : null, open: $isByDay ? (int) $input['start'] : 50, for: $input['for'] ?? null,
            split: ['admin' => $share($input['admin']), 'levels' => array_map($share, array_values($input['levels'])), 'social' => $share($input['social']), 'raise' => $share($input['raise'])]);

        DB::transaction(function () use ($product, $input, $rule, $rows, $user, $audit, $before): void {
            $points = array_slice(array_values(array_filter(array_map(trim(...), preg_split('/\R/', (string) ($input['points'] ?? '')) ?: []))), 0, 8);
            $product->fill(['name' => $input['name'], 'summary' => $input['summary'] ?? null, 'points' => $points, 'rule' => $rule->toArray(), ...($product->exists ? [] : ['position' => 10 + (int) Product::query()->max('position')])])->save();

            // Only a new price is kept as one. A home that is paid already keeps the old price and the old percentages.
            if (json_encode($product->price()?->rows) !== json_encode($rows)) {
                $product->prices()->where('starts_on', $input['starts_on'])->delete();
                $product->prices()->create(['starts_on' => $input['starts_on'], 'rows' => $rows, 'user_id' => $user->id]);
                $audit->record('package.priced', "package:{$product->id}", after: ['name' => $product->name, 'from' => $input['starts_on'], 'rows' => count($rows)]);
            }

            $audit->record($before === null ? 'package.added' : 'package.changed', "package:{$product->id}", $before, $product->only(['name', 'summary', 'points', 'rule']));
        });

        return redirect('/admin/packages?show=homes')->with('message', $before === null ? "{$product->name} is added. Switch it on when it may be sold." : 'Saved. Homes that are paid already keep the old price and percentages.');
    }

    /** @return array<string, mixed> */
    private function input(Request $request, ?PackageRule $old): array
    {
        // A package is for one kind of payer and one type of listing. The first packages are for all, and may stay so.
        $mayBeAll = fn (bool $wasAll): string => $wasAll ? 'nullable' : 'required';
        $percent = ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'];
        $isByDay = Campaign::tryFrom((string) $request->input('campaign'))?->byDay() ?? false;
        $input = $request->validate([
            'name' => ['required', 'string', 'max:60'], 'summary' => ['nullable', 'string', 'max:160'], 'points' => ['nullable', 'string', 'max:1000'], 'for' => [$mayBeAll($old !== null && $old->for === null), Rule::in(['agent', 'seller'])],
            'kinds' => [$mayBeAll($old !== null && $old->kinds === []), 'array'], 'kinds.*' => [Rule::enum(HomeKind::class)], 'campaign' => ['required', Rule::enum(Campaign::class)], 'start' => ['required', 'integer', 'min:1', $isByDay ? 'max:99' : 'max:100'], 'days' => [$isByDay ? 'required' : 'nullable', 'integer', 'min:2', 'max:365'],
            'credits' => ['required', 'integer', 'min:0', 'max:100000'], 'gift' => ['nullable', 'numeric', 'min:0', 'max:10000'], 'endsFree' => ['required', 'boolean'],
            'way' => ['required', Rule::in(['percent', 'fee'])], 'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Product::today()->toDateString()],
            'rows' => ['required', 'array', 'min:1', 'max:100'], 'rows.*.upto' => ['required', 'integer', 'min:1', 'max:1000000000', 'distinct'],
            'rows.*.intro' => ['exclude_unless:way,percent', 'required', 'numeric', 'min:0', 'max:50', 'decimal:0,4'], 'rows.*.social' => ['exclude_unless:way,percent', 'required', 'numeric', 'min:0', 'max:50', 'decimal:0,4'], 'rows.*.fee' => ['exclude_unless:way,fee', 'required', 'numeric', 'min:0', 'max:100000', 'decimal:0,2'],
            'admin' => $percent, 'levels' => ['required', 'array', 'size:6'], 'levels.*' => $percent, 'social' => $percent, 'raise' => $percent,
        ], [
            'required' => 'Please fill this in.', 'numeric' => 'Write a number.', 'integer' => 'Write a whole number.', 'decimal' => 'Too many numbers after the point.', 'min' => 'This is too low.', 'max' => 'This is too high.', 'rows.required' => 'Add at least one row.', 'rows.*.upto.distinct' => 'This amount is there twice.',
            'campaign.required' => 'Choose a package type.', 'for.required' => 'Choose agent or seller.', 'kinds.required' => 'Choose a listing type.', 'name.max' => 'At most 60 letters.', 'summary.max' => 'At most 160 letters.', 'starts_on.after_or_equal' => 'A price cannot start in the past.', 'start.max' => 'Something must be left for the days, so at most 99.',
        ]);
        $levels = array_map(floatval(...), array_values($input['levels']));

        if (round(array_sum($levels), 2) > 100) {
            throw ValidationException::withMessages(['levels' => 'Together they are '.round(array_sum($levels), 2).'%. More than 100% cannot be divided.']);
        }

        foreach ($levels as $at => $one) {
            if ($one > 0 && $at > 0 && $levels[$at - 1] <= 0) {
                throw ValidationException::withMessages(["levels.{$at}" => 'Give the level before this one a part first.']);
            }
        }

        foreach ($input['way'] === 'percent' ? $input['rows'] : [] as $at => $row) {
            if ((float) $row['intro'] + (float) $row['social'] <= 0) {
                throw ValidationException::withMessages(["rows.{$at}.intro" => 'One of the two must be more than 0.']);
            }
        }

        return $input;
    }
}
