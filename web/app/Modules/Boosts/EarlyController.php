<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use App\Platform\Roles\CurrentRole;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** For people who want to see homes first, and for the agent or seller who shows one. */
final class EarlyController
{
    public function __construct(private readonly Early $early, private readonly PublicHomes $homes, private readonly PlaceFinder $places, private readonly Till $till, private readonly Door $door, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] ?User $user): Response
    {
        abort_unless($this->early->isOn($user), 404);
        $pass = $user === null ? null : Pass::query()->where('user_id', $user->id)->first();
        $isMember = $pass !== null && $pass->ends_at->isFuture();
        $guest = $user === null ? [] : Guest::query()->where('user_id', $user->id)->pluck('listing_id')->all();
        $all = $this->homes->allEarly(500);
        $opens = Phase::query()->pluck('early_until', 'listing_id')->map(fn (CarbonImmutable $at): string => $at->toIso8601String());
        $slug = fn (PublicHome $home): string => $this->places->slug($home->suburb, $home->state, $home->postcode);
        $mine = array_values(array_filter($all, fn (PublicHome $home): bool => $isMember || in_array($home->id, $guest, true)));
        $fits = $pass === null ? [] : array_values(array_map(fn (PublicHome $home): int => $home->id, array_filter($mine, fn (PublicHome $home): bool => $pass->wantsHome($home, $slug($home)))));
        $counts = array_count_values(array_map(fn (PublicHome $home): string => $home->suburb, $all));
        arsort($counts);

        return Inertia::render('boosts/early', [
            'isMember' => $isMember, 'ends' => $isMember ? $pass->ends_at->toIso8601String() : null, 'signedIn' => $user !== null, 'canPay' => $this->till->isOpen($user), 'fits' => $fits,
            'homes' => array_map(fn (PublicHome $home): array => [...$home->card, 'visit' => $home->nextVisit, 'opens' => $opens[$home->id] ?? null], array_slice($mine, 0, 100)),
            'total' => count($all), 'suburbs' => array_slice(array_map(fn (string $name, int $count): array => ['name' => $name, 'count' => $count], array_keys($counts), $counts), 0, 12),
            'days' => (int) app(Settings::class)->get('early.days'), 'packs' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'days' => (int) $one['rule']['days'], 'price' => $one['from']], $this->till->shelf('early')),
            'wants' => ['places' => array_values(array_map(fn (Suburb $one): array => ['slug' => $one->slug, 'label' => $one->label()], $this->places->named($pass->wants['places'] ?? []))), 'most' => $pass->wants['most'] ?? null, 'beds' => $pass->wants['beds'] ?? null],
        ]);
    }

    public function buy(#[CurrentUser] User $user, Request $request): HttpResponse
    {
        abort_unless($this->early->isOn($user), 404);
        $id = (int) $request->validate(['product' => ['required', 'integer']])['product'];
        abort_unless(in_array($id, array_column($this->till->shelf('early'), 'id'), true), 404);

        return Inertia::location($this->till->buy($user, $this->current->get(), [new Order($id, null, 'see homes before everyone else')], '/early'));
    }

    public function wants(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['places' => ['array', 'max:10'], 'places.*' => ['string', 'max:100'], 'most' => ['nullable', 'integer', 'min:10000', 'max:1000000000'], 'beds' => ['nullable', 'integer', 'min:1', 'max:10']]);
        $pass = Pass::query()->where('user_id', $user->id)->where('ends_at', '>', now())->firstOrFail();
        $pass->update(['wants' => ['places' => array_keys($this->places->named(array_values($input['places'] ?? []))), 'most' => isset($input['most']) ? (int) $input['most'] : null, 'beds' => isset($input['beds']) ? (int) $input['beds'] : null]]);

        return back()->with('message', 'Saved. We tell you the moment one comes.');
    }

    public function enter(#[CurrentUser] User $user, string $token): RedirectResponse|Response
    {
        $guest = $this->early->enter($token, $user);

        return $guest === null ? Inertia::render('boosts/not-yours') : redirect("/property/{$guest->listing_id}");
    }

    /** For the page of a listing. */
    public function home(#[CurrentUser] User $user, int $id): JsonResponse
    {
        abort_unless($this->door->sells($user, $id), 404);
        $phase = Phase::query()->find($id);

        return response()->json(['on' => $this->early->isOn($user), 'phase' => $phase === null ? null : ['started' => $phase->started_at->toIso8601String(), 'early' => $phase->early_until->toIso8601String(), 'soon' => $phase->soon_until->toIso8601String()], 'guests' => Guest::query()->where('listing_id', $id)->orderBy('id')->get()->map(fn (Guest $one): array => ['id' => $one->id, 'email' => $one->email, 'opened' => $one->opened_at !== null]), 'members' => Pass::query()->where('ends_at', '>', now())->count()]);
    }

    public function plan(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        abort_unless($this->door->sells($user, $id), 404);
        $input = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:30'], 'soon' => ['required', 'integer', 'min:0', 'max:14']]);
        $this->early->plan($id, (int) $input['days'], (int) $input['soon']);

        return $this->home($user, $id);
    }

    public function invite(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        abort_unless($this->early->isOn($user) && $this->door->sells($user, $id) && Phase::query()->whereKey($id)->exists(), 404);
        $email = $request->validate(['email' => ['required', 'email:rfc,filter', 'max:190']])['email'];

        if (Guest::query()->where('listing_id', $id)->count() >= 50) {
            throw ValidationException::withMessages(['email' => 'You can invite 50 people for one home.']);
        }

        $this->early->invite($id, $email, $user);

        return $this->home($user, $id);
    }

    public function drop(#[CurrentUser] User $user, int $id, int $guest): JsonResponse
    {
        abort_unless($this->door->sells($user, $id), 404);
        Guest::query()->where('listing_id', $id)->whereKey($guest)->delete();

        return $this->home($user, $id);
    }
}
