<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Roles\CurrentRole;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** For agents and owners: be seen first, and see what it did. */
final class BoostsController
{
    public function __construct(private readonly Shop $shop, private readonly Effect $effect, private readonly OpenTimes $times, private readonly PublicHomes $homes, private readonly CurrentRole $current, private readonly Door $door, private readonly Till $till, private readonly Raises $raises) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $role = $this->current->get();
        $all = $this->times->sales($user, $role);
        $id = $request->integer('home') ?: (int) (array_key_first($all) ?? 0);
        $home = isset($all[$id]) ? $this->homes->find($id) : null;
        $rows = Boost::query()->whereIn('listing_id', [...array_keys($all), ...Boost::query()->where('user_id', $user->id)->limit(200)->pluck('listing_id')->all()])->orderByRaw('ends_at > now() desc')->orderByDesc('starts_at')->limit(60)->get();

        return Inertia::render('boosts/index', [
            'homes' => $all, 'home' => $home === null ? null : ['id' => $home->id, 'address' => $all[$id], 'photo' => $home->card['photos'][0] ?? null, 'price' => $home->card['price'], 'suburb' => $home->suburb, 'postcode' => $home->postcode, 'bonus' => $home->card['bonus'], 'early' => $home->status === 'early_access'],
            'shelf' => $home === null ? null : $this->shop->shelf($home), 'raise' => $home === null || ! $this->raises->isOn() ? null : $this->raises->quote($home), 'canPay' => $this->till->isOpen($user), 'again' => (bool) app(Settings::class)->get('boosts.again') ? (int) app(Settings::class)->get('boosts.helped') : null,
            'boosts' => $rows->map(fn (Boost $one): array => [...$this->row($one), 'address' => $all[$one->listing_id] ?? $this->times->home($one->listing_id)->fullAddress ?? 'A home']),
        ]);
    }

    public function buy(#[CurrentUser] User $user, Request $request): HttpResponse
    {
        $input = $request->validate(['home' => ['required', 'integer'], 'product' => ['nullable', 'integer', 'required_without:raise'], 'raise' => ['nullable', 'integer', 'min:1', 'max:100000']], ['raise.max' => 'That is too much for one raise.', 'raise.integer' => 'Type whole dollars.']);
        abort_unless($this->door->sells($user, (int) $input['home']), 404);

        if ($this->raises->isOn()) {
            return Inertia::location($this->raises->buy($user, $this->current->get(), $this->homes->find((int) $input['home']) ?? abort(404), (int) ($input['raise'] ?? 0)));
        }

        return Inertia::location($this->shop->buy($user, $this->current->get(), $this->homes->find((int) $input['home']) ?? abort(404), (int) ($input['product'] ?? 0)));
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $boost = Boost::query()->findOrFail($id);
        abort_unless($boost->user_id === $user->id || $this->door->sells($user, $boost->listing_id) || $user->is_staff, 404);

        return Inertia::render('boosts/show', ['boost' => [...$this->row($boost), 'address' => $this->times->home($boost->listing_id)->fullAddress ?? 'A home', 'home' => $boost->listing_id, 'before' => $boost->before, 'why' => $boost->ended_why, 'isAgain' => $boost->again_of !== null, 'again' => Boost::query()->where('again_of', $boost->id)->value('id')], 'days' => $this->effect->days($boost)]);
    }

    /** @return array<string, mixed> */
    private function row(Boost $one): array
    {
        return ['id' => $one->id, 'kind' => $one->kind, 'name' => $one->name, 'raise' => $one->raise, 'hasEnd' => $one->hasEnd(), 'paid' => $one->again_of === null ? $one->paid : 0, 'live' => $one->isLive(), 'starts' => $one->starts_at->toIso8601String(), 'ends' => $one->ends_at->toIso8601String(), 'was' => $one->before, 'effect' => $this->effect->of($one)];
    }
}
