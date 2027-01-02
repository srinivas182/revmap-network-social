<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\Access\Contracts\MobileProof;
use App\Modules\Leads\Contracts\ReferredLeads;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Every step of somebody who was referred, from the first word to the end. */
final readonly class Desk
{
    /** In one day, so nobody fills the lists of others. */
    public const MOST_A_DAY = 20;

    public function __construct(private PublicPeople $people, private ReferredLeads $leads, private Notifier $notifier, private MobileProof $proof, private Settings $settings, private Messenger $messenger) {}

    /** The words beside the box. The person who sends it says that they may. */
    public static function agreement(string $to): string
    {
        return "This person knows that I give their name and details to {$to}, and is happy to be called or emailed about it.";
    }

    /** Whether the person gets a code on their own mobile before anybody hears of them. */
    public function asksCode(): bool
    {
        return $this->settings->get('referrals.code') === true && $this->proof->canAsk();
    }

    public function days(): int
    {
        return (int) $this->settings->get('referrals.days');
    }

    /** An agent did not answer in time. False when the answer came in the same moment. */
    public function late(Referral $one): bool
    {
        return DB::transaction(function () use ($one): bool {
            $one = Referral::query()->with('agent')->lockForUpdate()->findOrFail($one->id);

            if ($one->step !== 'offered' || $one->offered_at?->gt(now()->subDays($this->days()))) {
                return false;
            }

            $this->back($one, 'expired', "{$one->agent?->name} did not answer in {$this->days()} days", null);

            return true;
        });
    }

    /** The member chose this agent, so the member chooses the next one too. SRE never does that for them. */
    private function back(Referral $one, string $answer, string $words, ?int $by): void
    {
        $name = $one->agent->name ?? 'The agent';
        DB::table('referral_answers')->insert(['referral_id' => $one->id, 'agent_id' => $one->agent_id, 'answer' => $answer, 'created_at' => now()]);
        $one->go('new', $by, $words, ['agent_id' => null, 'agency_id' => null, 'offered_at' => null]);
        $this->news($one, $answer === 'expired' ? "{$name} did not answer about {$one->name}" : "{$name} cannot take {$one->name} now", 'Open your list and choose another agent.');
    }

    /** The member chooses another agent, as long as nobody has the lead. */
    public function choose(Referral $one, int $agentId, string $agreement): void
    {
        $agent = $this->people->agents([$agentId])[$agentId] ?? null;

        if ($agent === null || $agentId === $one->user_id) {
            throw ValidationException::withMessages(['agent' => 'Choose an agent from the list.']);
        }

        if (in_array('rejected', $one->answersOf($agentId), true)) {
            throw ValidationException::withMessages(['agent' => "{$agent['name']} said no already. Choose somebody else."]);
        }

        // SRE can pass it on in the same moment.
        $one = Referral::query()->lockForUpdate()->findOrFail($one->id);
        abort_unless($one->step === 'new', 409, 'This changed already. Please open the page again.');
        // The home that they liked belongs to the agent before.
        $one->go('new', $one->user_id, "Chose {$agent['name']}", ['wish_id' => $agentId, 'invited' => null, ...($one->kind->goesToSre() ? [] : ['agreed' => $agreement, 'home_id' => null, 'home_words' => null])]);
        $one->kind->goesToSre() || $this->ask($one, $agentId, (int) $one->user_id);
    }

    /** The agent whom the sender invited is on SRE now. */
    public function joined(Referral $one): void
    {
        if ($one->wish_id !== null || $one->invited === null) {
            return;
        }

        $id = User::query()->whereRaw('lower(email) = ?', [Str::lower($one->invited['email'])])->value('id');
        $id !== null && isset($this->people->agents([(int) $id])[(int) $id]) && $one->update(['wish_id' => (int) $id]);
    }

    private function invite(Referral $one): void
    {
        if ($one->invited === null || ! $one->kind->goesToSre() || ! $this->messenger->canEmail()) {
            return;
        }

        $by = $one->user;
        $title = 'You are recommended as an agent';
        $link = url($by?->share_code === null ? '/join?role=agent' : "/r/{$by->share_code}?role=agent");
        $this->messenger->email($one->invited['email'], new Letter($title, $title, Str::before($one->invited['name'], ' '), ["{$by?->firstName()} knows somebody who wants to ".($one->kind === Kind::Seller ? 'sell' : 'let').' a home, and thought of you.', 'Join Social Real Estate as an agent. SRE then sends you this lead, and you decide if you take it.'], button: 'Join as an agent', link: $link, note: 'You do not know them? Then do nothing. We do not write again.', key: 'referrals.invite'));
    }

    /**
     * Keeps what was typed, for the sender alone.
     *
     * @param  array<string, mixed>  $input
     */
    public function draft(User $by, Role $role, Kind $kind, array $input, ?Referral $old): Referral
    {
        $one = $old ?? new Referral(['user_id' => $by->id, 'agreed' => '']);
        abort_if($old === null && Referral::query()->where('user_id', $by->id)->whereIn('step', array_keys(Referral::UNSENT))->count() >= self::MOST_A_DAY, 422, 'You have many drafts. Send or remove one first.');
        $one->fill([...self::fields($input), 'role' => $role->value, 'kind' => $kind, 'step' => 'draft', 'proved_at' => null])->save();

        return $one;
    }

    /** The code goes to the person, not to the sender. The person reads it out, so we know that they agree. */
    public function code(Referral $one, ?string $ip): void
    {
        $this->proof->send("referral.{$one->id}", (string) $one->phone, "Give it to {$one->user?->firstName()}, who sends your details to an agent on Social Real Estate. You did not ask for this? Then tell nobody.", $ip);
    }

    public function prove(Referral $one, string $code): void
    {
        $this->proof->check("referral.{$one->id}", (string) $one->phone, $code) || throw ValidationException::withMessages(['code' => 'This is not the right code, or it is too old. Ask them again, or send a new one.']);
        DB::transaction(function () use ($one): void {
            $one = Referral::query()->lockForUpdate()->findOrFail($one->id);

            if ($one->step === 'code') {
                $one->update(['proved_at' => now()]);
                $this->start($one);
            }
        });
    }

    /** From here on somebody else knows of it. */
    private function start(Referral $one): void
    {
        DB::table('referral_steps')->insert(['referral_id' => $one->id, 'user_id' => $one->user_id, 'step' => 'new', 'words' => $one->proved_at === null ? null : 'The person gave the code from their mobile', 'created_at' => now()]);
        $one->update(['step' => 'new']);
        $agent = $one->wish_id;
        $agent === null || $one->kind->goesToSre() || $this->ask($one, $agent, (int) $one->user_id);
        $this->invite($one);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function fields(array $input): array
    {
        return [...array_fill_keys(['name', 'phone', 'street', 'suburb', 'state', 'postcode', 'words', 'details', 'home_id', 'home_words', 'wish_id', 'invited'], null), ...array_intersect_key($input, array_flip(['name', 'phone', 'street', 'suburb', 'state', 'postcode', 'words', 'details', 'home_id', 'home_words', 'wish_id', 'invited'])), 'email' => isset($input['email']) ? Str::lower((string) $input['email']) : null];
    }

    /** @param array<string, mixed> $input checked already */
    public function send(User $by, Role $role, Kind $kind, array $input, ?int $agentId, ?Referral $draft = null, ?string $ip = null, bool $asksCode = false): Referral
    {
        if (Referral::query()->sent()->where('user_id', $by->id)->where('created_at', '>=', now()->subDay())->count() >= self::MOST_A_DAY) {
            throw ValidationException::withMessages(['name' => 'That is enough for one day. Please send the next one tomorrow.']);
        }

        $one = DB::transaction(function () use ($by, $role, $kind, $input, $agentId, $draft, $asksCode): Referral {
            // Two presses at the same moment make one.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["referrals.{$by->id}"]);
            $email = isset($input['email']) ? Str::lower((string) $input['email']) : null;
            $phone = $input['phone'] ?? null;
            $same = Referral::query()->where('user_id', $by->id)->sent()->where('kind', $kind->value)->whereNull('ended_at')->where('created_at', '>', now()->subDays(90))
                ->where(fn ($any) => $any->when($email !== null, fn ($query) => $query->orWhere('email', $email))->when($phone !== null, fn ($query) => $query->orWhere('phone', $phone)))
                // One person can own or want more than one property. The same property twice would pay twice (Hitesh, 2 January 2027).
                ->get(['id', 'street', 'suburb', 'postcode', 'home_id'])->contains(fn (Referral $was): bool => $kind->goesToSre() ? self::place($was->only(['street', 'suburb', 'postcode'])) === self::place($input) : $was->home_id === (isset($input['home_id']) ? (int) $input['home_id'] : null));

            if ($same) {
                throw ValidationException::withMessages(['name' => $kind->goesToSre() || isset($input['home_id']) ? 'You sent this person for this property already. You find it in the list below. Another property is fine.' : 'You sent this person already. You find them in the list below. Choose a property to send them for that one.']);
            }

            $one = $draft ?? new Referral(['user_id' => $by->id]);
            $one->fill([...self::fields([...$input, 'details' => Details::measured($kind, $input['details'] ?? null)]), 'wish_id' => $agentId, 'role' => $role->value, 'kind' => $kind, 'agreed' => $input['agreement'], 'step' => $asksCode ? 'code' : 'draft', 'created_at' => now()])->save();
            $asksCode || $this->start($one);

            return $one;
        });
        $asksCode && $this->code($one, $ip);

        return $one;
    }

    /** @param array<string, mixed> $of "12 Bay Rd." and "12 bay road" are one place */
    private static function place(array $of): string
    {
        $street = (string) preg_replace(['/[^a-z0-9\/]+/', '/\b(rd)\b/', '/\b(st)\b/', '/\b(ave|av)\b/', '/\b(dr)\b/', '/\b(ct)\b/', '/\b(pl)\b/', '/\b(hwy)\b/'], [' ', 'road', 'street', 'avenue', 'drive', 'court', 'place', 'highway'], Str::lower(Str::ascii((string) ($of['street'] ?? ''))));

        return trim($street).'|'.Str::lower(trim((string) ($of['suburb'] ?? ''))).'|'.($of['postcode'] ?? '');
    }

    /** SRE passes it on to the agent whom the member chose. Only the suburb and the first name are shown until the agent says yes. */
    public function offer(Referral $one, int $agentId, User $by): void
    {
        $this->ask($one, $agentId, $by->id);
    }

    private function ask(Referral $one, int $agentId, int $by): void
    {
        $agent = $this->people->agents([$agentId])[$agentId] ?? null;
        $user = User::query()->find($agentId);

        if ($agent === null || $user === null) {
            throw ValidationException::withMessages(['agent' => 'This agent cannot take people now. The member can choose another one.']);
        }

        if ($one->user_id === $agentId) {
            throw ValidationException::withMessages(['agent' => 'This agent sent it. The member can choose another one.']);
        }

        $one->go('offered', $by, $agent['name'], ['agent_id' => $agentId, 'agency_id' => $agent['agencyId'], 'offered_at' => now()]);
        $where = $one->suburb ?? 'your area';
        $title = $one->home_words === null ? "SRE has a {$one->kind->value} for you in {$where}" : "A {$one->kind->value} for {$one->home_words}";
        $this->notifier->tell($user, new Alert(AlertKind::Lead, "referral.{$one->id}.offered.{$agentId}", $title, 'Say yes, and you see who it is.', '/refer', new Letter($title, $title, $user->firstName(), [$one->kind->goesToSre() ? "Somebody in {$where} wants to talk to an agent, and SRE thought of you." : "{$one->user?->firstName()} sends you a {$one->kind->value}.", "Accept it in {$this->days()} days, and you see the name and the phone number. After that it goes back to the person who sent it."], button: 'Look and decide', link: url('/refer'), key: 'referrals.offered')));
    }

    public function answer(Referral $one, User $agent, bool $yes): void
    {
        if ($yes) {
            $this->hand($one, $agent->id, $agent->id);
            $this->news($one, "{$one->name} has an agent now", 'An agent said yes and calls soon.');

            return;
        }

        $one->setRelation('agent', $agent);
        $this->back($one, 'rejected', "{$agent->name} said no", $agent->id);
    }

    /** From now on it is a lead of this agent, on their own board. */
    private function hand(Referral $one, int $agentId, int $by): void
    {
        $agent = $this->people->agents([$agentId])[$agentId] ?? throw ValidationException::withMessages(['agent' => 'This agent cannot take people now. Choose another one.']);
        $about = "Referred {$one->kind->value}".($one->place() === '' ? '' : ": {$one->place()}");
        $lead = $this->leads->take($one->id, $agentId, $agent['agencyId'], $about, $one->name, $one->email, $one->phone, self::said($one), $one->agreed);
        $one->go('working', $by, $agent['name'], ['agent_id' => $agentId, 'agency_id' => $agent['agencyId'], 'lead_id' => $lead]);
    }

    /** What the sender wrote, with the answers under it, so the lead has all of it. */
    private static function said(Referral $one): ?string
    {
        $lines = array_map(fn (array $line): string => "{$line['label']}: {$line['value']}", Details::lines($one->kind, $one->details));
        $one->home_words === null || array_unshift($lines, "About: {$one->home_words}");
        $one->words === null || $lines[] = $one->words;

        return $lines === [] ? null : mb_substr(implode("\n", $lines), 0, 2000);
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
        $user === null || $this->notifier->tell($user, new Alert(AlertKind::Lead, "referral.{$one->id}.{$one->step}.".DB::table('referral_steps')->where('referral_id', $one->id)->count(), $title, $words, '/refer', new Letter($title, $title, $user->firstName(), [$words], button: 'Open my list', link: url('/refer'), key: 'referrals.news')));
    }
}
