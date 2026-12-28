<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\Leads\Contracts\ReferredLeads;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Every step of somebody who was referred, from the first word to the end. */
final readonly class Desk
{
    /** In one day, so nobody fills the lists of others. */
    public const MOST_A_DAY = 20;

    public function __construct(private PublicPeople $people, private ReferredLeads $leads, private Notifier $notifier) {}

    /** The words beside the box. The person who sends it says that they may. */
    public static function agreement(string $to): string
    {
        return "This person knows that I give their name and details to {$to}, and is happy to be called or emailed about it.";
    }

    /** @param array<string, mixed> $input checked already */
    public function send(User $by, Role $role, Kind $kind, array $input, ?int $agentId): Referral
    {
        if (Referral::query()->where('user_id', $by->id)->where('created_at', '>=', now()->subDay())->count() >= self::MOST_A_DAY) {
            throw ValidationException::withMessages(['name' => 'That is enough for one day. Please send the next one tomorrow.']);
        }

        return DB::transaction(function () use ($by, $role, $kind, $input, $agentId): Referral {
            // Two presses at the same moment make one.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["referrals.{$by->id}"]);
            $email = isset($input['email']) ? Str::lower((string) $input['email']) : null;
            $phone = $input['phone'] ?? null;
            $same = Referral::query()->where('user_id', $by->id)->where('kind', $kind->value)->whereNull('ended_at')->where('created_at', '>', now()->subDays(90))
                ->where(fn ($any) => $any->when($email !== null, fn ($query) => $query->orWhere('email', $email))->when($phone !== null, fn ($query) => $query->orWhere('phone', $phone)))->exists();

            if ($same) {
                throw ValidationException::withMessages(['name' => 'You sent this person already. You find them in the list below.']);
            }

            $one = Referral::query()->create([...array_intersect_key($input, array_flip(['name', 'phone', 'street', 'suburb', 'state', 'postcode', 'words'])), 'email' => $email, 'user_id' => $by->id, 'role' => $role->value, 'kind' => $kind, 'agreed' => $input['agreement']]);
            DB::table('referral_steps')->insert(['referral_id' => $one->id, 'user_id' => $by->id, 'step' => 'new', 'words' => null, 'created_at' => now()]);
            $agentId === null || $kind->goesToSre() || $this->hand($one, $agentId, $by->id);

            return $one;
        });
    }

    /** SRE asks an agent to take it. Only the suburb and the first name are shown until the agent says yes. */
    public function offer(Referral $one, int $agentId, User $by): void
    {
        $agent = $this->people->agents([$agentId])[$agentId] ?? null;
        $user = User::query()->find($agentId);

        if ($agent === null || $user === null) {
            throw ValidationException::withMessages(['agent' => 'This agent cannot take people now. Choose another one.']);
        }

        if ($one->user_id === $agentId) {
            throw ValidationException::withMessages(['agent' => 'This agent sent it. Choose somebody else, or give it back to them by hand.']);
        }

        $one->go('offered', $by->id, $agent['name'], ['agent_id' => $agentId, 'agency_id' => $agent['agencyId'], 'offered_at' => now()]);
        $where = $one->suburb ?? 'your area';
        $title = "SRE has a {$one->kind->value} for you in {$where}";
        $this->notifier->tell($user, new Alert(AlertKind::Lead, "referral.{$one->id}.offered.{$agentId}", $title, 'Say yes, and you see who it is.', '/refer', new Letter($title, $title, $user->firstName(), ["Somebody in {$where} wants to talk to an agent, and SRE thought of you.", 'Say yes, and you see the name and the phone number. Say no, and we ask somebody else.'], button: 'Look and decide', link: url('/refer'), key: 'referrals.offered')));
    }

    public function answer(Referral $one, User $agent, bool $yes): void
    {
        if ($yes) {
            $this->hand($one, $agent->id, $agent->id);
            $this->news($one, "{$one->name} has an agent now", 'An agent said yes and calls soon.');

            return;
        }

        $one->go('new', $agent->id, 'The agent said no', ['agent_id' => null, 'agency_id' => null, 'offered_at' => null]);
    }

    /** From now on it is a lead of this agent, on their own board. */
    private function hand(Referral $one, int $agentId, int $by): void
    {
        $agent = $this->people->agents([$agentId])[$agentId] ?? throw ValidationException::withMessages(['agent' => 'This agent cannot take people now. Choose another one.']);
        $about = "Referred {$one->kind->value}".($one->place() === '' ? '' : ": {$one->place()}");
        $lead = $this->leads->take($one->id, $agentId, $agent['agencyId'], $about, $one->name, $one->email, $one->phone, $one->words, $one->agreed);
        $one->go('working', $by, $agent['name'], ['agent_id' => $agentId, 'agency_id' => $agent['agencyId'], 'lead_id' => $lead]);
    }

    public function end(Referral $one, bool $isWon, ?string $why, ?User $by): void
    {
        $one->go($isWon ? 'won' : 'lost', $by?->id, $why, ['ended_why' => $why]);
        $isWon && $this->news($one, "Good news about {$one->name}", 'It is done. Thank you for sending them.');
    }

    /** The agent made the listing, or chose it. */
    public function listed(Referral $one, int $listingId, User $by): void
    {
        $one->go('listed', $by->id, null, ['listing_id' => $listingId]);
        $this->news($one, "The home of {$one->name} is listed", 'You can follow it in your list.');
    }

    private function news(Referral $one, string $title, string $words): void
    {
        $user = $one->user_id === null ? null : User::query()->find($one->user_id);
        $user === null || $this->notifier->tell($user, new Alert(AlertKind::Lead, "referral.{$one->id}.{$one->step}", $title, $words, '/refer', new Letter($title, $title, $user->firstName(), [$words], button: 'Open my list', link: url('/refer'), key: 'referrals.news')));
    }
}
