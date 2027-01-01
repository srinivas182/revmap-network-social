<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Offers\Contracts\HomeOffers;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Tools\Contracts\BuyerTotals;
use App\Platform\Audit\Audit;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The seller follows their home: what happens now, the visits, the weekly reports, and the chats when the agent allows it. */
final class FollowController
{
    public function __construct(private readonly OwnerHomes $homes) {}

    public function show(#[CurrentUser] User $user, Numbers $numbers, HomeViews $views, OpenTimes $times, PublicPeople $people, AgencyDirectory $directory, int $id): Response
    {
        $seller = $this->seller($user, $id);
        $home = $this->homes->of([$id])[$id] ?? abort(404);
        $agent = $home->byOwner || $home->agentId === null ? null : ($people->agents([$home->agentId])[$home->agentId] ?? null);
        $extra = DB::table('seller_homes')->where('listing_id', $id)->first();
        $ask = Ask::query()->where(['listing_id' => $id, 'user_id' => $user->id, 'status' => 'chosen'])->first();

        return Inertia::render('sellers/follow', [
            'offers' => app(HomeOffers::class)->of($id, null), 'life' => ($life = app(PackageLife::class)->of([$id])[$id] ?? null)['byOwner'] ?? false ? $life : null, 'bills' => app(PackageLife::class)->bills($user, $id),
            'rated' => $home->isDraft ? null : app(BuyerTotals::class)->of($id), 'home' => SellController::view($home), 'todo' => $home->isDraft ? $home->missing : [], 'numbers' => $numbers->now($id), 'days' => collect($views->days($id, 28))->map(fn (int $total, string $day): array => ['at' => $day, 'total' => $total])->values(),
            'agent' => $agent === null ? null : ['id' => $agent['id'], 'name' => $agent['name'], 'photo' => $agent['photo'], 'phone' => $agent['phone'], 'slug' => $agent['slug'], 'agency' => $agent['agencyId'] === null ? null : ($directory->names([$agent['agencyId']])[$agent['agencyId']] ?? null)],
            'visits' => array_map(fn (OpenTime $one): array => ['id' => $one->id, 'start' => $one->start->toIso8601String(), 'end' => $one->end->toIso8601String()], array_slice($times->next($id), 0, 6)), 'zone' => $home->zone,
            'note' => $extra?->note === null ? null : ['words' => $extra->note, 'at' => CarbonImmutable::parse($extra->note_at)->toIso8601String()], 'reads' => (bool) ($extra->may_read ?? false) && ! $home->byOwner, 'wantsReport' => $seller->wants_report, 'card' => $ask->card_id ?? Card::query()->where(['listing_id' => $id, 'user_id' => $user->id])->value('id'),
            'reports' => Report::query()->where('listing_id', $id)->orderByDesc('week')->limit(26)->get()->map(fn (Report $one): array => ['id' => $one->id, 'week' => $one->week->toDateString(), 'numbers' => $one->numbers, 'advice' => $one->advice, 'note' => $one->note]),
            'advice' => $home->isLive ? Numbers::advice([...$this->today($numbers->now($id)), 'openTimes' => count($times->next($id)), 'photos' => $home->photos, 'days' => $home->daysOn ?? 0], $home->byOwner) : [],
        ]);
    }

    public function report(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->seller($user, $id)->update(['wants_report' => (bool) $request->validate(['on' => ['required', 'boolean']])['on']]);

        return back()->with('message', $request->boolean('on') ? 'You get the report each Monday.' : 'No more emails. The reports stay here.');
    }

    /** The owner paid for the package, and does not sell any more. */
    public function end(#[CurrentUser] User $user, PackageLife $packages, int $id): RedirectResponse
    {
        $this->seller($user, $id);
        $packages->stop($user, $id);

        return back()->with('message', 'Your home is off the site, and the package has ended.');
    }

    /** One press in the email. */
    public function stop(int $id): Response
    {
        Seller::query()->whereKey($id)->update(['wants_report' => false]);

        return Inertia::render('sellers/stopped');
    }

    public function invitation(Request $request, string $token): Response|RedirectResponse
    {
        $one = $this->invited($token);
        $user = $request->user();

        // The way back to this page is kept, so the home opens right after joining.
        if ($user === null) {
            $request->session()->put(['url.intended' => url("/sell/join/{$token}"), 'join-as' => $one->email]);

            return redirect(User::query()->where('email', $one->email)->exists() ? '/login' : '/join?role=seller');
        }

        return Inertia::render('sellers/join', ['token' => $token, 'address' => $this->homes->of([$one->listing_id])[$one->listing_id]->address ?? 'your home', 'email' => $one->email, 'isMine' => $one->email === Str::lower($user->email), 'me' => $user->email]);
    }

    public function join(#[CurrentUser] User $user, Memberships $memberships, Audit $audit, PayAsk $asks, string $token): RedirectResponse
    {
        $one = $this->invited($token);
        abort_unless($one->email === Str::lower($user->email), 403, 'This invitation is for another email.');
        Seller::query()->where(['listing_id' => $one->listing_id, 'user_id' => $user->id])->whereKeyNot($one->id)->delete();
        $one->update(['user_id' => $user->id, 'status' => 'active', 'token' => null]);
        $memberships->join($user, Role::Seller);
        $audit->record('seller.joined', "listing:{$one->listing_id}");

        $home = $this->homes->of([$one->listing_id])[$one->listing_id] ?? null;

        // The agent chose "Seller Paid", so the package is the next step.
        if ($one->is_to_pay && $home !== null && $home->isDraft && $home->needsPackage) {
            $asks->now($one->invited_by === null ? 'Your agent' : (string) User::query()->whereKey($one->invited_by)->value('name'), $one->listing_id, $home->address, $user->id);

            return redirect("/publish?homes={$one->listing_id}")->with('message', 'Welcome. Choose a package, and your home goes live.');
        }

        return redirect("/sell/homes/{$one->listing_id}")->with('message', 'Welcome. This is your home, live.');
    }

    private function invited(string $token): Seller
    {
        return Seller::query()->where(['token' => $token, 'status' => 'invited'])->where('created_at', '>', now()->subDays(30))->firstOrFail();
    }

    private function seller(User $user, int $id): Seller
    {
        return Seller::query()->where(['listing_id' => $id, 'user_id' => $user->id, 'status' => 'active'])->firstOrFail();
    }

    /**
     * @param  array<string, int>  $now
     * @return array<string, int>
     */
    private function today(array $now): array
    {
        return [...$now, 'peopleBefore' => 0, 'shares' => max(1, $now['shares'])];
    }
}
