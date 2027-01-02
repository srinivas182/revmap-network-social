<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Billing\Contracts\PrepaidPackages;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What passes between a seller and an agent: ask, answer, choose, stay, and part again. */
final readonly class Desk
{
    /** So a seller compares a few, and does not write to everyone. */
    public const MOST = 3;

    public function __construct(private OwnerHomes $homes, private Conversations $talks, private Notifier $notifier, private Audit $audit, private PrepaidPackages $packages) {}

    public static function agreement(string $agent): string
    {
        return "Send my name, email, phone and the details of my home to {$agent}, so they can answer me. Social Real Estate gives them to nobody else.";
    }

    /** @param array{name: string, email: string, phone: string|null} $contact */
    public function ask(Card $card, int $agentId, ?int $agencyId, string $agent, array $contact, ?string $message): Ask
    {
        $this->refuseIf($card->asks()->where('status', 'chosen')->exists(), 'You have an agent for this home.');
        $this->refuseIf($agentId === $card->user_id, 'This is you.');
        $this->refuseIf($card->asks()->whereIn('status', ['asked', 'answered'])->count() >= self::MOST, 'You can ask '.self::MOST.' agents at a time. Say no to one first.');
        $this->refuseIf($card->asks()->where('agent_id', $agentId)->whereIn('status', ['asked', 'answered'])->exists(), 'You asked this agent already.');
        $ask = $card->asks()->create(['user_id' => $card->user_id, 'agent_id' => $agentId, 'agency_id' => $agencyId, 'contact' => $contact, 'agreed' => self::agreement($agent), 'message' => $message, 'status' => 'asked']);
        $this->tell($agentId, "seller-ask.{$ask->id}", $card->is_rental ? 'An owner asks you to rent out a home' : 'An owner asks you to sell a home', $card->address(), "/sellers?ask={$ask->id}", ["{$contact['name']} wants to {$card->verb()} {$card->address()}, and asks what you charge.", 'Answer with your fee, so they can compare. They see your answer at once.'], 'Answer');

        return $ask;
    }

    /** @param array{percent: float|null, fixed: int|null, weeks: float|null, marketing: int, days: int, answer: string|null} $offer */
    public function answer(Ask $ask, array $offer): void
    {
        $this->refuseIf(! in_array($ask->status, ['asked', 'answered'], true), 'This request is closed.');
        $ask->update([...$offer, 'status' => 'answered', 'answered_at' => now()]);
        $this->tell($ask->user_id, "seller-answer.{$ask->id}.".now()->getTimestamp(), "{$ask->agent->name} answered you", $ask->card->address(), "/sell/cards/{$ask->card_id}", ["{$ask->agent->name} tells you what it costs to {$ask->card->verb()} {$ask->card->address()}.", 'You see the whole sum before you choose.'], 'See the answer');
    }

    public function refuse(Ask $ask, ?string $why): void
    {
        $this->refuseIf(! in_array($ask->status, ['asked', 'answered'], true), 'This request is closed.');
        $ask->update(['status' => 'no', 'answer' => $why, 'answered_at' => now()]);
        $this->tell($ask->user_id, "seller-answer.{$ask->id}.no", "{$ask->agent->name} cannot help now", $why ?? 'Ask another agent.', "/sell/cards/{$ask->card_id}", ["{$ask->agent->name} cannot {$ask->card->verb()} {$ask->card->address()} now.", $why ?? 'You can ask another agent.'], 'Ask another agent');
    }

    public function drop(Ask $ask): void
    {
        $this->refuseIf(! in_array($ask->status, ['asked', 'answered'], true), 'This request is closed.');
        $ask->loadMissing('card')->update(['status' => 'closed', 'ended_at' => now()]);
        $this->tell($ask->agent_id, "seller-closed.{$ask->id}", 'The owner chose another way', $ask->card->address(), "/sellers?ask={$ask->id}");
    }

    /** The seller chooses. The agent starts with everything that the seller typed. */
    public function choose(Ask $ask, User $by): int
    {
        return DB::transaction(function () use ($ask, $by): int {
            $card = Card::query()->lockForUpdate()->with(['proofs', 'asks'])->findOrFail($ask->card_id);
            $this->refuseIf($card->asks->contains('status', 'chosen'), 'You have an agent for this home already.');
            $this->refuseIf($card->asks->firstWhere('id', $ask->id)?->status !== 'answered', 'This agent has not answered yet.');
            $this->refuseIf(! $card->isProved(), 'First, show SRE that the home is yours.');
            $home = $card->listing_id;

            if ($home !== null) {
                $this->homes->hand($home, $ask->agent_id, $ask->agency_id, $by);
            } else {
                $home = $this->homes->forAgent($ask->agent_id, $ask->agency_id, $card->forListing(), $by, $card->is_rental);
            }

            $ask->update(['status' => 'chosen', 'chosen_at' => now(), 'stays_until' => today()->addDays($ask->days ?? 0), 'listing_id' => $home]);
            $card->update(['way' => 'agent', 'listing_id' => $home]);
            $this->link($home, $card->user_id);

            foreach ($card->asks->whereIn('status', ['asked', 'answered'])->where('id', '<>', $ask->id) as $other) {
                $this->drop($other);
            }

            $bought = $card->is_rental ? null : $this->packages->of($card->user_id, $this->homes->place($card->only(Card::ADDRESS)));
            $this->audit->record('seller.chose-agent', "listing:{$home}", after: ['agent' => $ask->agent_id]);
            $this->tell($ask->agent_id, "seller-chosen.{$ask->id}", 'You are chosen', $card->address(), "/listings/{$home}", ["{$ask->contact['name']} chose you to {$card->verb()} {$card->address()}.", 'Sign your own agency agreement with them first. It is between you two, and SRE is not part of it.', 'The home waits in My listings, with what the owner typed already.', ...($bought === null ? [] : ["Seller Paid: they bought the {$bought['name']} package. You list the home, and pay SRE nothing for it."])], 'Open the home');

            return $home;
        });
    }

    /** The seller wants to go. Before the agreed day the agent must say yes. */
    public function leave(Ask $ask, string $why, User $by): bool
    {
        $this->refuseIf($ask->status !== 'chosen', 'This has ended already.');

        if (! $ask->isBound()) {
            $this->part($ask, $why, $by);

            return true;
        }

        $ask->update(['leave_asked_at' => now(), 'leave_reason' => $why, 'leave_answer' => null]);
        $this->tell($ask->agent_id, "seller-leave.{$ask->id}.".now()->getTimestamp(), 'Your seller asks to end', $ask->card->address(), "/sellers?ask={$ask->id}", ["{$ask->contact['name']} asks to end before {$ask->stays_until?->format('j F Y')}. They wrote: {$why}", 'Say yes or no. Your own agreement with them still counts.'], 'Answer');

        return false;
    }

    public function release(Ask $ask, bool $ok, ?string $why, User $by): void
    {
        $this->refuseIf($ask->status !== 'chosen', 'This has ended already.');

        if ($ok) {
            $this->part($ask, $why ?? $ask->leave_reason ?? 'The agent ended it.', $by);

            return;
        }

        $this->refuseIf($ask->leave_asked_at === null, 'Nobody asked to end this.');
        $ask->update(['leave_asked_at' => null, 'leave_answer' => $why]);
        $this->tell($ask->user_id, "seller-stay.{$ask->id}.".now()->getTimestamp(), "{$ask->agent->name} said no", $why ?? 'Your agreement goes on.', "/sell/cards/{$ask->card_id}", ["{$ask->agent->name} does not end it before {$ask->stays_until?->format('j F Y')}.", $why ?? 'After that day you can end it yourself.', 'Does it feel wrong? The office for consumers in your state helps for free, or ask SRE.'], 'See your home');
    }

    private function part(Ask $ask, string $why, User $by): void
    {
        DB::transaction(function () use ($ask, $why, $by): void {
            $isOff = $ask->listing_id === null || $this->homes->takeOff($ask->listing_id, $by);
            $ask->update(['status' => 'ended', 'ended_at' => now(), 'leave_asked_at' => null, 'leave_reason' => $why]);
            $ask->card->update(['way' => null, 'listing_id' => null]);

            if ($ask->listing_id !== null) {
                Seller::query()->where(['listing_id' => $ask->listing_id, 'user_id' => $ask->user_id])->update(['status' => 'ended']);
                $this->talks->closeTo($ask->listing_id, $ask->user_id);
                $this->homes->askToPay($ask->listing_id, null);
            }

            $this->audit->record('seller.parted', "card:{$ask->card_id}", after: ['agent' => $ask->agent_id], reason: $why);
            $address = $ask->card->address();
            $this->tell($ask->user_id, "seller-parted.{$ask->id}", 'You can choose again', $address, "/sell/cards/{$ask->card_id}", ["You and {$ask->agent->name} ended for {$address}.", $isOff ? 'The home is off the site. Choose another agent'.($ask->card->is_rental ? '.' : ', or sell it yourself where that is open.') : 'We asked the agent to take the home off in their own system. Choose another agent when you want.'], 'Choose again');
            $this->tell($ask->agent_id, "seller-parted.{$ask->id}.agent", 'You and the owner ended', $address, "/sellers?ask={$ask->id}", ["The work for {$address} with you has ended.", $isOff ? 'The home is off the site. Your leads stay with you.' : 'Please take the home off in your CRM today. SRE looks after 3 days.'], 'See it');
        });
    }

    /** From now on this person may follow the home. */
    public function link(int $listingId, int $userId): void
    {
        Seller::query()->updateOrCreate(['listing_id' => $listingId, 'user_id' => $userId], ['status' => 'active', 'token' => null]);
    }

    /** @param list<string> $lines */
    public function tell(int $userId, string $key, string $title, string $words, string $link, array $lines = [], string $button = 'Open'): void
    {
        $user = User::query()->find($userId);
        $user === null || $this->notifier->tell($user, new Alert(AlertKind::Sale, $key, $title, $words, $link, $lines === [] ? null : new Letter($title, $title, $user->firstName(), $lines, button: $button, link: url($link), key: 'sellers.news')));
    }

    private function refuseIf(bool $when, string $words): void
    {
        if ($when) {
            throw ValidationException::withMessages(['ask' => $words]);
        }
    }
}
