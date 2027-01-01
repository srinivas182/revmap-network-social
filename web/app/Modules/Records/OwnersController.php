<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Sellers\Contracts\OwnerCards;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A card that an agent started goes to its owner. And the agent whom an owner calls their own, free to change. */
final class OwnersController
{
    public function __construct(private readonly Desk $desk, private readonly OwnerCards $cards, private readonly Notifier $notifier) {}

    public function send(#[CurrentUser] User $user, Messenger $messenger, int $card): RedirectResponse
    {
        [$record, $home] = $this->desk->open($user, $card);
        $gift = Gift::query()->where('record_id', $record->id)->firstOrFail();
        $problem = match (true) {
            ! $messenger->canEmail() => 'Emails are not on yet.',
            $gift->sent >= Gift::MOST_SENT => 'We sent it '.Gift::MOST_SENT.' times. Please call them.',
            $gift->sent_at?->isAfter(now()->subMinutes(10)) ?? false => 'We sent it a moment ago. Wait ten minutes before you send it again.', default => null,
        };
        $problem === null || throw ValidationException::withMessages(['send' => $problem]);

        $token = Str::random(40);
        $gift->update(['token_hash' => hash('sha256', $token), 'sent_at' => now(), 'sent' => $gift->sent + 1]);
        $photos = $record->photos->where('kind', 'photo')->count();
        $messenger->email($gift->email, new Letter("The Property Card of {$home['address']}", 'Your home, room by room', Str::before($gift->name, ' '), [
            "{$user->name} started a Property Card for your home at {$home['address']}. It has {$record->rooms->count()} rooms and {$photos} ".Str::plural('photo', $photos).'.',
            'With your yes it is yours alone. It is free. Use it for your insurer, or when you sell one day.',
        ], button: 'See my Property Card', link: url("/property-card/take/{$token}"), note: 'This is not your home, or you do not want it? Press the button and say no, and we delete it. Without an answer we delete it after '.Gift::DAYS.' days.', replyTo: $user->email, key: 'records.take'));

        return back()->with('message', "We sent an email to {$gift->name}.");
    }

    public function show(#[CurrentUser] User $user, string $token): Response
    {
        $gift = $this->gift($user, $token);

        return Inertia::render('records/take', ['token' => $token, 'isMine' => $this->isFor($user, $gift->email), 'me' => $user->email, 'from' => $gift->agent->name, 'isAgent' => true, 'rooms' => $gift->record->rooms()->count(), 'photos' => $gift->record->photos()->where('kind', 'photo')->count(), 'address' => $this->isFor($user, $gift->email) ? $this->cards->find($gift->agent, $gift->record->card_id)['address'] ?? '' : null]);
    }

    public function take(#[CurrentUser] User $user, Request $request, Transfer $transfer, string $token): RedirectResponse
    {
        $input = $request->validate(['yes' => ['required', 'boolean']]);
        $gift = $this->gift($user, $token);
        abort_unless($this->isFor($user, $gift->email), 403, 'This card is for another email.');
        $card = $gift->record->card_id;
        $agent = $gift->agent;

        if (! $input['yes']) {
            $this->cards->remove($agent, $card);
            $this->notifier->tell($agent, new Alert(AlertKind::Card, "card.no.{$gift->id}", "{$gift->name} does not want the Property Card", 'We deleted it, with its photos.', '/property-card'));

            return redirect('/dashboard')->with('message', 'Thank you. The card and its photos are deleted.');
        }

        DB::transaction(function () use ($transfer, $gift, $agent, $user): void {
            $transfer->hand($gift->record, $agent, $user);
            $gift->delete();
        });
        $this->notifier->tell($agent, new Alert(AlertKind::Card, "card.yes.{$gift->id}", "{$gift->name} took the Property Card", 'It is theirs alone now. They see you as their agent.', '/property-card'));

        return redirect("/property-card/{$card}")->with('message', 'Your Property Card. Only you see it now.');
    }

    public function find(Request $request, PublicPeople $people): JsonResponse
    {
        $words = trim((string) $request->string('find')->limit(60, ''));

        return response()->json(['agents' => mb_strlen($words) < 2 ? [] : array_values(array_map(fn (array $one): array => self::agent($one, $people), $people->agents($people->findAgents($words, 8))))]);
    }

    public function choose(#[CurrentUser] User $user, Request $request, PublicPeople $people, int $card): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $input = $request->validate(['agent' => ['present', 'nullable', 'integer']]);
        abort_if($input['agent'] !== null && $people->agents([(int) $input['agent']]) === [], 404);
        $record->update(['agent_id' => $input['agent']]);

        return back()->with('message', $input['agent'] === null ? 'You have no agent here now.' : 'Saved. Only you see it. We told nobody.');
    }

    /** @return array{id: int, name: string, slug: string, photo: string|null, agency: string|null}|null */
    public static function of(Record $record, PublicPeople $people): ?array
    {
        $one = $record->agent_id === null ? null : ($people->agents([$record->agent_id])[$record->agent_id] ?? null);

        return $one === null ? null : self::agent($one, $people);
    }

    /**
     * @param  array{id: int, name: string, slug: string, photo: string|null, agencyId: int|null, ...}  $one
     * @return array{id: int, name: string, slug: string, photo: string|null, agency: string|null}
     */
    private static function agent(array $one, PublicPeople $people): array
    {
        return ['id' => $one['id'], 'name' => $one['name'], 'slug' => $one['slug'], 'photo' => $one['photo'], 'agency' => $one['agencyId'] === null ? null : ($people->agencies([$one['agencyId']])[$one['agencyId']]['name'] ?? null)];
    }

    private function gift(User $user, string $token): Gift
    {
        $open = Gift::query()->with(['record', 'agent'])->where('created_at', '>', now()->subDays(Gift::DAYS));
        // A number opens it only for the email that it was sent to. The long link of the email says so itself.
        $gift = ctype_digit($token) && strlen($token) < 13 ? self::waiting($user)->with(['record', 'agent'])->find((int) $token) : $open->where('token_hash', hash('sha256', $token))->first();

        return $gift ?? abort(410, 'This link has ended, or was used already. Ask for a new one.');
    }

    /** @return Builder<Gift> cards that wait for the yes of this person, who proved this email */
    public static function waiting(User $user): Builder
    {
        return Gift::query()->where('email', $user->email_verified_at === null ? '' : Str::lower($user->email))->whereNotNull('sent_at')->where('created_at', '>', now()->subDays(Gift::DAYS));
    }

    private function isFor(User $user, string $email): bool
    {
        return $user->email_verified_at !== null && Str::lower($user->email) === Str::lower($email);
    }

    /** @return array<string, list<mixed>> for a card that an agent starts with the owner beside them */
    public static function rules(): array
    {
        return ['owner_name' => ['nullable', 'required_with:owner_email', 'string', 'max:60'], 'owner_email' => ['nullable', 'required_with:owner_name', 'email', 'max:190'], 'said_yes' => ['exclude_without:owner_email', 'accepted']];
    }
}
