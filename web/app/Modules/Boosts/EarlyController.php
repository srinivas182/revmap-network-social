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
    public function __construct(private readonly Early $early, private readonly PublicHomes $homes, private readonly PlaceFinder $places, private readonly Till $till, private readonly Door $door, private readonly CurrentRole $current, private readonly Friends $friends, private readonly Report $report) {}

    public function index(#[CurrentUser] ?User $user, Request $request): Response
    {
        abort_unless($this->early->isOn($user), 404);
        $pass = $user === null ? null : Pass::query()->where('user_id', $user->id)->first();
        $isMember = $pass !== null && $pass->ends_at->isFuture();
        $guest = $user === null ? [] : Guest::query()->where('user_id', $user->id)->pluck('listing_id')->all();
        $all = $this->homes->allEarly(500);
        $phases = Phase::query()->get()->keyBy('listing_id');
        $isPro = $user !== null && $this->door->isPro($user);
        $friend = $user === null ? [] : Invite::homesOf($user->id);
        $slug = fn (PublicHome $home): string => $this->places->slug($home->suburb, $home->state, $home->postcode);
        $mine = array_values(array_filter($all, fn (PublicHome $home): bool => $isPro || in_array($home->id, $guest, true) || ($phases->get($home->id)?->step() !== 'agents' && ($isMember || in_array($home->id, $friend, true)))));
        $fits = $pass === null ? [] : array_values(array_map(fn (PublicHome $home): int => $home->id, array_filter($mine, fn (PublicHome $home): bool => $pass->wantsHome($home, $slug($home)))));
        // A member opens a home only after the days of the agents, so only those count as open.
        $open = array_filter($all, fn (PublicHome $home): bool => $phases->get($home->id)?->step() !== 'agents');
        $next = $phases->only(array_map(fn (PublicHome $home): int => $home->id, array_filter($all, fn (PublicHome $home): bool => $phases->get($home->id)?->step() === 'agents')))->min('agents_until');
        $counts = array_count_values(array_map(fn (PublicHome $home): string => $home->suburb, $open));
        arsort($counts);

        return Inertia::render('boosts/early', [
            // People without a key read the suburb, the bedrooms and the day, when the agent wants that.
            'soon' => array_values(array_map(fn (PublicHome $home): array => ['suburb' => $home->suburb, 'state' => $home->state, 'beds' => $home->beds, 'opens' => (string) $phases->get($home->id)?->early_until->toIso8601String()], array_filter($all, fn (PublicHome $home): bool => $phases->get($home->id)?->is_teased === true && ! in_array($home->id, array_map(fn (PublicHome $one): int => $one->id, $mine), true)))),
            'isPro' => $isPro, 'areas' => $this->report->areas(), 'isFull' => $request->boolean('full'), 'seen' => count($friend), 'mostHomes' => Invite::HOMES, 'invites' => $user === null ? [] : $this->friends->mine($user), 'left' => $user === null ? 0 : $this->friends->left($user), 'usual' => app(Settings::class)->get('early.agent-days'),
            'isMember' => $isMember, 'ends' => $isMember ? $pass->ends_at->toIso8601String() : null, 'signedIn' => $user !== null, 'canPay' => $this->till->isOpen($user) && $this->isWorth(count($all)), 'isEmpty' => ! $this->isWorth(count($all)), 'fits' => $fits,
            // The first three stand here. All of them are in the search, with the map and every filter.
            'mine' => count($mine),
            'homes' => array_map(fn (PublicHome $home): array => [...$home->card, 'visit' => $home->nextVisit, 'opens' => $phases->get($home->id)?->early_until->toIso8601String(), 'step' => $phases->get($home->id)?->step() ?? 'members', 'members' => $phases->get($home->id)?->agents_until?->toIso8601String()], array_slice($mine, 0, 3)),
            'total' => count($open), 'first' => count($all) - count($open), 'next' => $next?->toIso8601String(), 'suburbs' => array_slice(array_map(fn (string $name, int $count): array => ['name' => $name, 'count' => $count], array_keys($counts), $counts), 0, 12),
            'days' => (int) app(Settings::class)->get('early.days'), 'packs' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'days' => (int) $one['rule']['days'], 'price' => $one['from'], 'later' => $one['later']], $this->till->shelf('early')),
            'wants' => ['places' => array_values(array_map(fn (Suburb $one): array => ['slug' => $one->slug, 'label' => $one->label()], $this->places->named($pass->wants['places'] ?? []))), 'most' => $pass->wants['most'] ?? null, 'beds' => $pass->wants['beds'] ?? null],
        ]);
    }

    /** Nobody pays for an empty page (Wes, 1 January 2027). */
    private function isWorth(int $homes): bool
    {
        return $homes >= (int) app(Settings::class)->get('early.least-homes');
    }

    /** Where somebody goes after paying: the homes in the search, or the page that says when the next one opens. */
    public function now(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $request->session()->reflash();

        return redirect($this->door->open($user) === [] ? '/early' : '/search?early=1');
    }

    public function buy(#[CurrentUser] User $user, Request $request): HttpResponse
    {
        abort_unless($this->early->isOn($user), 404);
        abort_unless($this->isWorth(count($this->homes->allEarly(500))), 409, 'There are too few homes in Early Access now. Look again soon.');
        $id = (int) $request->validate(['product' => ['required', 'integer']])['product'];
        abort_unless(in_array($id, array_column($this->till->shelf('early'), 'id'), true), 404);

        return Inertia::location($this->till->buy($user, $this->current->get(), [new Order($id, null, 'see homes before everyone else')], '/early/homes'));
    }

    public function wants(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['places' => ['array', 'max:10'], 'places.*' => ['string', 'max:100'], 'most' => ['nullable', 'integer', 'min:10000', 'max:1000000000'], 'beds' => ['nullable', 'integer', 'min:1', 'max:10']]);
        $pass = Pass::query()->where('user_id', $user->id)->where('ends_at', '>', now())->firstOrFail();
        $pass->update(['wants' => ['places' => array_keys($this->places->named(array_values($input['places'] ?? []))), 'most' => isset($input['most']) ? (int) $input['most'] : null, 'beds' => isset($input['beds']) ? (int) $input['beds'] : null]]);

        return back()->with('message', 'Saved. We tell you the moment one comes.');
    }

    /** A member shows this one home to one person. */
    public function friend(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        abort_unless($this->early->isOn($user) && $this->friends->mayInvite($user, $id), 404);
        $this->friends->invite($user, $id, $request->validate(['email' => ['required', 'email:rfc,filter', 'max:190']], ['email.required' => 'Type their email.', 'email.email' => 'Type a full email address.'])['email']);

        return response()->json(['left' => $this->friends->left($user)]);
    }

    public function enter(#[CurrentUser] User $user, string $token): RedirectResponse|Response
    {
        $invite = Invite::query()->where('token', $token)->first();

        if ($invite !== null) {
            return $user->email_verified_at !== null && strtolower($user->email) === $invite->email ? redirect($this->friends->accept($invite, $user)) : Inertia::render('boosts/not-yours');
        }

        $guest = $this->early->enter($token, $user);

        return $guest === null ? Inertia::render('boosts/not-yours') : redirect("/property/{$guest->listing_id}");
    }

    /** For the page of a listing. */
    public function home(#[CurrentUser] User $user, int $id): JsonResponse
    {
        abort_unless($this->door->sells($user, $id), 404);
        $phase = Phase::query()->find($id);

        return response()->json(['on' => $this->early->isOn($user), 'steps' => $this->report->steps($id), 'all' => (int) app(Settings::class)->get('early.campaign-days'), 'phase' => $phase === null ? null : ['step' => $phase->step(), 'teased' => $phase->is_teased, 'agents' => $phase->agents_until?->toIso8601String(), 'started' => $phase->started_at->toIso8601String(), 'early' => $phase->early_until->toIso8601String(), 'soon' => $phase->soon_until->toIso8601String()], 'guests' => Guest::query()->where('listing_id', $id)->orderBy('id')->get()->map(fn (Guest $one): array => ['id' => $one->id, 'email' => $one->email, 'opened' => $one->opened_at !== null]), 'members' => Pass::query()->where('ends_at', '>', now())->count()]);
    }

    public function plan(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        abort_unless($this->door->sells($user, $id), 404);
        $input = $request->validate(['agents' => ['required', 'integer', 'min:0', 'max:60'], 'days' => ['required', 'integer', 'min:1', 'max:60'], 'soon' => ['required', 'integer', 'min:0', 'max:14']]);
        $this->early->plan($id, (int) $input['agents'], (int) $input['days'], (int) $input['soon']);

        return $this->home($user, $id);
    }

    public function tease(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        abort_unless($this->door->sells($user, $id), 404);
        $this->early->tease($id, (bool) $request->validate(['on' => ['required', 'boolean']])['on']);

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
