<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Sharing\Contracts\ShareLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A paid member invites somebody to one home (Wes, 30 December 2026). A guest sees three different homes at most, from all members together.
 * Whoever sent the first invitation that was accepted brought this person.
 */
final readonly class Friends
{
    public function __construct(private Door $door, private PublicHomes $homes, private ShareLinks $links, private Messenger $messenger, private Notifier $notifier) {}

    /** Members and agents may, from the day that members see the home. */
    public function mayInvite(User $user, int $listingId): bool
    {
        return Phase::query()->find($listingId)?->step() === 'members' && (Door::isMember($user->id) || $this->door->isPro($user)) && ! $this->door->sells($user, $listingId);
    }

    public function left(User $user): int
    {
        return max(0, Invite::A_DAY - Invite::query()->where('invited_by', $user->id)->where('created_at', '>=', today('Australia/Melbourne'))->count());
    }

    public function invite(User $by, int $listingId, string $email): Invite
    {
        $email = Str::lower(trim($email));
        $home = $this->homes->early($listingId) ?? abort(404);
        $known = User::query()->where('email', $email)->whereNotNull('email_verified_at')->first();
        $seen = $known === null ? [] : Invite::homesOf($known->id);
        $wrong = match (true) {
            $email === Str::lower($by->email) => 'This is you.',
            Invite::query()->where(['listing_id' => $listingId, 'invited_by' => $by->id, 'email' => $email])->exists() => 'You invited this person to this home already.',
            $this->left($by) === 0 => 'You can send '.Invite::A_DAY.' invitations a day. Please go on tomorrow.',
            $known !== null && count($seen) >= Invite::HOMES && ! in_array($listingId, $seen, true) => 'This person has seen '.Invite::HOMES.' homes as a guest. They need a membership for more.',
            default => null,
        };
        $wrong === null || throw ValidationException::withMessages(['email' => $wrong]);
        $invite = Invite::query()->create(['listing_id' => $listingId, 'invited_by' => $by->id, 'email' => $email, 'token' => Str::random(40)]);
        $what = implode(', ', array_filter([$home->beds ? "{$home->beds} bed" : null, $home->category, "in {$home->suburb}"]));
        $this->messenger->email($email, new Letter("{$by->name} wants to show you a home", 'See it before everyone else', 'there', ["{$by->name} is an Early Access member and invites you to see one home: {$what}.", 'Join free or sign in with this email, and you see it. As a guest you can see up to '.Invite::HOMES.' homes.', 'Please keep it to yourself until it is open to everyone.'], button: 'See the home', link: url("/early/in/{$invite->token}"), note: "Do you not know {$by->name}? Then do nothing.", key: 'early.friend'));

        return $invite;
    }

    /** @return string where the person goes now */
    public function accept(Invite $invite, User $user): string
    {
        $had = $this->door->mayOpen($invite->listing_id, $user->id);
        $yes = DB::transaction(function () use ($invite, $user, $had): bool {
            // Two invitations pressed at the same moment must not both be the first.
            DB::select('select pg_advisory_xact_lock(?, ?)', [7_801, $user->id]);
            $seen = Invite::homesOf($user->id);

            if ($invite->refresh()->accepted_at !== null) {
                return true;
            }

            if (! in_array($invite->listing_id, $seen, true) && count($seen) >= Invite::HOMES) {
                return false;
            }

            // Who could see the home already was not brought by anybody.
            $isFirst = ! $had && ! Invite::query()->where(['listing_id' => $invite->listing_id, 'user_id' => $user->id])->whereNotNull('accepted_at')->exists();
            $invite->update(['user_id' => $user->id, 'accepted_at' => now(), 'is_first' => $isFirst]);

            return true;
        });

        if (! $yes) {
            return '/early?full=1';
        }

        $home = $this->homes->early($invite->listing_id);
        $by = User::query()->find($invite->invited_by);

        if ($invite->is_first && $by !== null && $home !== null) {
            $invite->wasChanged('accepted_at') && $this->notifier->tell($by, new Alert(AlertKind::Early, "early.friend.{$invite->id}", 'Your invitation was accepted', "Your guest sees the home in {$home->suburb} now.", '/early'));

            // Through the own link of the member, so the home counts for them like any other share.
            return Str::after($this->links->make($by, "/property/{$invite->listing_id}", "A home in {$home->suburb}", 0, false)['link'], url('/'));
        }

        return "/property/{$invite->listing_id}";
    }

    /** @return list<array{id: int, email: string, home: string, link: int, state: string, on: string}> */
    public function mine(User $user): array
    {
        return array_values(Invite::query()->where('invited_by', $user->id)->latest('id')->limit(50)->get()->map(fn (Invite $one): array => [
            'id' => $one->id, 'email' => $one->email, 'home' => (string) ($this->homes->early($one->listing_id)->card['address'] ?? $this->homes->find($one->listing_id)->card['address'] ?? 'A home that has gone'), 'link' => $one->listing_id,
            'state' => $one->accepted_at === null ? 'sent' : ($one->is_first ? 'first' : 'second'), 'on' => ($one->accepted_at ?? $one->created_at)->toIso8601String(),
        ])->all());
    }
}
