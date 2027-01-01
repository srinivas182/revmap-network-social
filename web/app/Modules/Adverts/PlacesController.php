<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Models\User;
use App\Modules\Billing\Contracts\SpotPrices;
use App\Modules\Listings\Contracts\HomeCounts;
use App\Modules\Stays\Contracts\StayCounts;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\StaffArea;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What each postcode earns, which places are empty, and what a place costs there. */
final class PlacesController
{
    public function __construct(private readonly HomeCounts $homes, private readonly StayCounts $stays, private readonly Features $features, private readonly SpotPrices $prices, private readonly CurrentRole $current) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search')->limit(40, ''));
        $sort = in_array($request->query('sort'), ['income', 'homes'], true) ? $request->query('sort') : 'chance';
        $mayStays = $this->features->enabled('module.stays', $request->user());
        $isStays = $mayStays && $request->query('for') === 'stays';
        $homes = $isStays ? $this->stays->byPostcode() : $this->homes->byPostcode();
        $of = Spot::values($isStays);
        $prices = $this->prices->now();
        $live = Advert::query()->toBase()->where('status', 'live')->whereIn('spot', $of)->where('starts_on', '<=', today())->where('ends_on', '>=', today())->selectRaw('postcode, spot, count(*) as total')->groupBy('postcode', 'spot')->get()->groupBy('postcode');
        $income = Advert::query()->toBase()->where('status', 'live')->whereIn('spot', $of)->where('created_at', '>', now()->subYear())->selectRaw('postcode, sum(paid) as total')->groupBy('postcode')->pluck('total', 'postcode');
        $waits = DB::table('advert_waits')->whereIn('spot', $of)->selectRaw('postcode, count(*) as total')->groupBy('postcode')->pluck('total', 'postcode');
        $spots = Spot::of($isStays);
        $most = count($spots) * Spot::SHARED_BY;
        $rows = collect(array_unique([...array_map(strval(...), array_keys($homes)), ...array_map(strval(...), $live->keys()->all()), ...array_map(strval(...), $income->keys()->all())]))->map(function (string $code) use ($homes, $prices, $live, $income, $waits, $spots, $most): array {
            $here = $live->get($code, collect())->pluck('total', 'spot');
            $places = array_map(fn (Spot $spot): array => ['spot' => $spot->value, 'taken' => (int) ($here[$spot->value] ?? 0), 'price' => $prices[$spot->value]['by'][$code] ?? $prices[$spot->value]['all'] ?? null, 'own' => isset($prices[$spot->value]['by'][$code])], $spots);
            $taken = array_sum(array_column($places, 'taken'));

            return ['postcode' => $code, 'suburb' => $homes[$code]['suburb'] ?? null, 'homes' => $homes[$code]['homes'] ?? 0, 'taken' => $taken, 'empty' => $most - $taken, 'income' => (int) ($income[$code] ?? 0), 'waits' => (int) ($waits[$code] ?? 0), 'places' => $places];
        })->when($search !== '', fn ($all) => $all->filter(fn (array $one): bool => str_starts_with($one['postcode'], $search) || str_contains(Str::lower((string) $one['suburb']), Str::lower($search))));
        // Most homes with most empty places: that is where a local business has most to win.
        $sorted = $rows->sortByDesc(fn (array $one): int => match ($sort) {
            'income' => $one['income'], 'homes' => $one['homes'], default => $one['homes'] * $one['empty'],
        })->values();
        $months = Advert::query()->toBase()->where('status', 'live')->whereIn('spot', $of)->where('created_at', '>=', now()->subMonths(11)->startOfMonth())->selectRaw("to_char(created_at, 'YYYY-MM') as month, sum(paid) as total")->groupBy('month')->pluck('total', 'month');

        return Inertia::render('adverts/places', [
            'for' => $isStays ? 'stays' : 'homes', 'mayStays' => $mayStays, 'search' => $search, 'sort' => $sort, 'spots' => array_map(fn (Spot $one): array => ['value' => $one->value, 'label' => $one->label(), 'price' => $prices[$one->value]['all'] ?? null, 'isOn' => $prices[$one->value]['isOn'] ?? false], $spots), 'rows' => $sorted->take(100), 'total' => $sorted->count(), 'share' => Spot::SHARED_BY,
            'mayPrice' => $this->current->get()?->can(StaffArea::Money) === true,
            'numbers' => ['income' => (int) $income->sum(), 'taken' => (int) $rows->sum('taken'), 'places' => $rows->count() * $most, 'none' => $rows->where('homes', '>', 0)->where('taken', 0)->count(), 'waits' => (int) $waits->sum()],
            'months' => array_map(fn (int $ago): array => ['at' => $at = now()->startOfMonth()->subMonths($ago)->format('Y-m'), 'total' => (int) ($months[$at] ?? 0)], range(11, 0)),
        ]);
    }

    public function price(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['spot' => ['required', Rule::enum(Spot::class)], 'postcode' => ['nullable', 'digits:4'], 'price' => ['nullable', Rule::requiredIf($request->input('postcode') === null), 'numeric', 'min:1', 'max:10000']], ['price.required' => 'Give a price.']);
        $cents = isset($input['price']) ? (int) round((float) $input['price'] * 100) : null;
        $this->prices->set($user, (int) $input['spot'], $input['postcode'] ?? null, $cents);

        return back()->with('message', $cents === null ? 'This postcode has the usual price again.' : 'The new price counts from now. Paid adverts keep theirs.');
    }
}
