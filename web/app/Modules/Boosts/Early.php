<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeStages;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Early Access: when each home opens, who hears of it, and who is let in. */
final readonly class Early
{
    public function __construct(private HomeStages $stages, private PublicHomes $homes, private OpenTimes $times, private PlaceFinder $places, private Settings $settings, private Features $features, private Notifier $notifier, private Messenger $messenger) {}

    public function isOn(?User $user = null): bool
    {
        return $this->features->enabled('early.on', $user);
    }

    /** The home changed. A home that starts in Early Access gets an end, so it can never stay hidden by mistake. */
    public function follow(int $listingId, string $status): void
    {
        $phase = Phase::query()->find($listingId);

        if ($status === 'early_access' && $phase === null) {
            $plan = DB::table('home_phase_plans')->where('listing_id', $listingId)->first();
            $agents = now()->toImmutable()->addDays((int) ($plan->agent_days ?? $this->settings->get('early.agent-days')));
            $early = $agents->addDays((int) ($plan->early_days ?? $this->settings->get('early.days')));
            Phase::query()->create(['listing_id' => $listingId, 'started_at' => now(), 'agents_until' => $agents, 'is_teased' => (bool) ($plan->is_teased ?? false), 'early_until' => $early, 'soon_until' => $early->addDays((int) ($plan->soon_days ?? $this->settings->get('early.soon-days')))]);
            DB::table('home_phase_plans')->where('listing_id', $listingId)->delete();
        } elseif (! in_array($status, ['early_access', 'coming_soon'], true)) {
            $phase?->delete();
        }

        $this->write($listingId, $status);
    }

    /** Keeps the day of each step, also after the home is sold. */
    private function write(int $listingId, string $status): void
    {
        $run = Run::query()->where('listing_id', $listingId)->latest('id')->first();

        if ($status === 'early_access' && ($run === null || $run->ended_at !== null)) {
            $home = $this->homes->early($listingId);
            $home === null || Run::query()->create(['listing_id' => $listingId, 'suburb' => $home->suburb, 'state' => $home->state, 'postcode' => $home->postcode, 'started_at' => now()]);

            return;
        }

        if ($run === null) {
            return;
        }

        $how = match ($status) {
            'sold' => 'sold', 'let' => 'let', 'withdrawn', 'off_market' => 'off', default => null,
        };
        $isOpen = in_array($status, ['active', 'under_offer', 'coming_soon'], true);
        // Back from a pause it is the same time on the market.
        $run->update(['public_at' => $isOpen ? $run->public_at ?? now() : $run->public_at, 'ended_at' => $how === null ? null : $run->ended_at ?? now(), 'how' => $how]);
    }

    /**
     * The agent or the seller changes the days. People were told when they may see the home, so a step only gets shorter,
     * and in its last 24 hours nothing changes any more.
     *
     * @param  int  $agents  days of step 1
     * @param  int  $members  days of step 2
     */
    public function plan(int $listingId, int $agents, int $members, int $soon): void
    {
        DB::transaction(function () use ($listingId, $agents, $members, $soon): void {
            $phase = Phase::query()->lockForUpdate()->findOrFail($listingId);

            if ($phase->next()->lte(now()->addDay())) {
                throw ValidationException::withMessages(['days' => 'The next step starts in less than 24 hours, so nothing changes any more.']);
            }

            $isFirst = $phase->step() === 'agents';
            // Step 1 is over, or there was none: its day stays.
            $one = $isFirst ? $phase->started_at->addDays($agents) : ($phase->agents_until ?? $phase->started_at);
            $two = $one->addDays($members);
            $wrong = match (true) {
                $two->gt($phase->early_until) => 'The home can open sooner, not later. People were told the day.',
                $isFirst && $phase->agents_until !== null && $one->gt($phase->agents_until) => 'Step 1 can get shorter, not longer.',
                ($isFirst ? $one : $two)->lte(now()->addDay()) => 'The next step must be more than 24 hours away, so people hear it in time.', default => null,
            };
            $wrong === null || throw ValidationException::withMessages(['days' => $wrong]);
            $phase->update(['agents_until' => $isFirst ? $one : $phase->agents_until, 'early_until' => $two, 'soon_until' => $two->addDays($soon)]);
        });
    }

    /** Coming soon, on or off. It changes no day, so it may change at any time. */
    public function tease(int $listingId, bool $on): void
    {
        Phase::query()->findOrFail($listingId)->update(['is_teased' => $on]);
    }

    public function invite(int $listingId, string $email, User $by): void
    {
        $email = Str::lower($email);
        $guest = Guest::query()->firstOrCreate(['listing_id' => $listingId, 'email' => $email], ['token' => Str::random(40), 'invited_by' => $by->id, 'user_id' => User::query()->where('email', $email)->whereNotNull('email_verified_at')->value('id')]);
        $home = $this->times->home($listingId) ?? abort(404);
        $this->messenger->email($email, new Letter("{$by->name} shows you a home first", 'See it before everyone else', 'there', ["{$by->name} invites you to see {$home->fullAddress} before it is open to everyone.", 'Please keep it to yourself until then. The invitation is only for you.'], button: 'See the home', link: url("/early/in/{$guest->token}"), note: 'Do you not know them? Then do nothing.', key: 'early.invite'));
    }

    /** The invitation works for the person who got the email, and for nobody they send it to. */
    public function enter(string $token, User $user): ?Guest
    {
        $guest = Guest::query()->where('token', $token)->first();

        if ($guest === null || $user->email_verified_at === null || Str::lower($user->email) !== $guest->email) {
            return null;
        }

        $guest->update(['user_id' => $user->id, 'opened_at' => $guest->opened_at ?? now()]);

        return $guest;
    }

    public function paid(int $userId, int $days, int $billId): void
    {
        DB::transaction(function () use ($userId, $days, $billId): void {
            $pass = Pass::query()->lockForUpdate()->firstOrNew(['user_id' => $userId], ['ends_at' => now()]);

            // The same message can come twice. One bill counts once. More time comes on top of what is left.
            if (! isset($pass->bills[$billId])) {
                $pass->fill(['ends_at' => $pass->ends_at->max(now())->addDays($days), 'bills' => $pass->bills + [$billId => $days], 'told_end_at' => null])->save();
            }
        });
    }

    /** The money went back, so the days of that bill go, and other days stay. */
    public function unpaid(int $userId, int $billId): void
    {
        DB::transaction(function () use ($userId, $billId): void {
            $pass = Pass::query()->lockForUpdate()->where('user_id', $userId)->first();

            if ($pass !== null && ($pass->bills[$billId] ?? 0) > 0) {
                $pass->update(['ends_at' => $pass->ends_at->subDays($pass->bills[$billId])->max(now()), 'bills' => [$billId => 0] + $pass->bills]);
            }
        });
    }

    public function tick(): int
    {
        $done = 0;

        // Homes from before the steps were written down.
        foreach (Phase::query()->whereNotIn('listing_id', Run::query()->select('listing_id')->whereNull('ended_at'))->limit(500)->pluck('listing_id') as $id) {
            $this->write((int) $id, 'early_access');
            Run::query()->where('listing_id', $id)->whereNull('ended_at')->update(['started_at' => Phase::query()->whereKey($id)->value('started_at')]);
        }

        foreach (Phase::query()->where('early_until', '<=', now())->orderBy('listing_id')->limit(500)->get() as $phase) {
            $stage = $this->stages->stage($phase->listing_id);

            if ($stage === 'early_access') {
                $done += (int) $this->stages->next($phase->listing_id, 'early_access', $phase->soon_until->isFuture() ? 'coming_soon' : 'active');
            } elseif ($stage === 'coming_soon' && ! $phase->soon_until->isFuture()) {
                $done += (int) $this->stages->next($phase->listing_id, 'coming_soon', 'active');
            } elseif ($stage !== 'coming_soon') {
                $phase->delete();
            }
        }

        $this->isOn() && $this->tellMembers();
        $this->tellEnding();

        return $done;
    }

    private function tellMembers(): void
    {
        foreach (Phase::query()->whereNull('told_at')->where('early_until', '>', now())->where(fn (Builder $step) => $step->whereNull('agents_until')->orWhere('agents_until', '<=', now()))->orderBy('listing_id')->limit(50)->get() as $phase) {
            $phase->update(['told_at' => now()]);
            Run::query()->where('listing_id', $phase->listing_id)->whereNull('ended_at')->whereNull('members_at')->update(['members_at' => now()]);
            $home = $this->homes->early($phase->listing_id);

            if ($home === null) {
                continue;
            }

            $suburb = $this->places->slug($home->suburb, $home->state, $home->postcode);
            $facts = implode(', ', array_filter([$home->beds ? "{$home->beds} bed" : null, $home->category, (string) $home->card['price']]));

            foreach (Pass::query()->with('user')->where('ends_at', '>', now())->lazyById(200) as $pass) {
                $pass->user === null || ! $pass->wantsHome($home, $suburb) || $this->notifier->tell($pass->user, new Alert(AlertKind::Early, "early.{$home->id}", "New in {$home->suburb}, before everyone else", $facts, "/property/{$home->id}"));
            }
        }
    }

    private function tellEnding(): void
    {
        foreach (Pass::query()->with('user')->whereNull('told_end_at')->whereBetween('ends_at', [now(), now()->addDays(3)])->limit(500)->get() as $pass) {
            $pass->update(['told_end_at' => now()]);
            $day = $pass->ends_at->setTimezone('Australia/Melbourne')->format('l j F');
            $pass->user === null || $this->notifier->tell($pass->user, new Alert(AlertKind::Early, "pass.{$pass->id}.{$pass->ends_at->getTimestamp()}", "Your Early Access ends on {$day}", 'Nothing is charged by itself. You can add more time.', '/early'));
        }
    }
}
