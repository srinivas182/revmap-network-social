<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The lists of leads: what a member sent, and what came to an agent. */
final readonly class Rows
{
    private const MOST = 300;

    public function __construct(private Values $values, private Bonuses $bonuses) {}

    /** @return list<array<string, mixed>> what this member sent, with drafts, the newest first */
    public function sent(User $user, ?Kind $kind): array
    {
        $all = Referral::query()->where('user_id', $user->id)->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))->with(['agent:id,name', 'wish:id,name'])->latest('id')->limit(self::MOST)->get();
        $last = DB::table('referral_answers')->whereIn('referral_id', $all->modelKeys())->orderBy('id')->pluck('answer', 'referral_id');

        return array_values($all->map(function (Referral $one) use ($last): array {
            $isDraft = isset(Referral::UNSENT[$one->step]);
            // The agent said no, or nothing. SRE looks for the next one.
            $state = $one->step === 'new' && isset($last[$one->id]) ? $last[$one->id] : $one->state();
            $isHidden = $one->step === 'offered' && $one->kind->goesToSre();

            return [...$this->facts($one), 'name' => $one->name, 'place' => $one->place(), 'phone' => $one->phone, 'email' => $one->email, 'words' => $one->words, 'state' => $isDraft ? 'pending' : $state, 'submitted' => ! $isDraft, 'step' => $one->step,
                'agent' => $isHidden ? $one->wish?->name : ($one->agent->name ?? $one->wish->name ?? $one->invited['name'] ?? null), 'invited' => $one->invited !== null && $one->wish_id === null, 'why' => $one->step === 'lost' ? $one->ended_why : null, 'at' => $one->created_at->toIso8601String()];
        })->all());
    }

    /**
     * What came to this agent. Before a yes: a first name, the suburb, and what the person wants. No number, no street.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(User $agent, ?Kind $kind): array
    {
        $of = fn () => Referral::query()->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))->with('user:id,name');
        $now = $of()->where('agent_id', $agent->id)->latest('id')->limit(self::MOST)->get()->map(function (Referral $one): array {
            $isOpen = $one->step !== 'offered';

            return [...$this->facts($one), 'name' => $isOpen ? $one->name : self::first($one), 'place' => $isOpen ? $one->place() : self::suburb($one), 'phone' => $isOpen ? $one->phone : null, 'email' => $isOpen ? $one->email : null, 'words' => $isOpen ? $one->words : null, 'state' => $one->state(), 'step' => $one->step, 'from' => $one->user?->firstName(),
                'until' => $isOpen ? null : $one->offered_at?->addDays(app(Desk::class)->days())->toIso8601String(), 'lead' => $one->lead_id, 'rate' => $one->rate === null ? null : Bonuses::percent($one->rate), 'fee' => $one->fee, 'at' => ($one->offered_at ?? $one->created_at)->toIso8601String()];
        });
        $gone = DB::table('referral_answers')->where('agent_id', $agent->id)->orderByDesc('id')->limit(100)->get()->keyBy('referral_id');
        $was = $of()->whereKey($gone->keys())->where(fn ($any) => $any->whereNull('agent_id')->orWhere('agent_id', '<>', $agent->id))->get()->map(fn (Referral $one): array => [
            ...$this->facts($one), 'lines' => [], 'home' => null, 'name' => self::first($one), 'place' => self::suburb($one), 'phone' => null, 'email' => null, 'words' => null, 'state' => $gone[$one->id]->answer, 'step' => 'gone', 'from' => $one->user?->firstName(), 'until' => null, 'lead' => null, 'rate' => null, 'fee' => null, 'at' => $gone[$one->id]->created_at,
        ]);

        return [...$now->values()->all(), ...$was->values()->all()];
    }

    /**
     * What an agent agrees to when they accept.
     *
     * @return array{rate: string|null, fee: int|null}
     */
    public function costs(User $agent): array
    {
        return ['rate' => $this->bonuses->isOn() ? Bonuses::percent($this->values->of($agent->id)['rate']) : null, 'fee' => $this->bonuses->forTenants() ? $this->bonuses->leastFee() : null];
    }

    /** @return array<string, mixed> */
    private function facts(Referral $one): array
    {
        return ['id' => $one->id, 'code' => $one->code(), 'type' => $one->kind->value, 'kind' => $one->kind->label(), 'toSre' => $one->kind->goesToSre(), 'home' => $one->home_words, 'lines' => Details::lines($one->kind, $one->details), 'proved' => $one->proved_at !== null, 'listing' => $one->listing_id];
    }

    private static function first(Referral $one): string
    {
        return strtok($one->name, ' ') ?: 'Someone';
    }

    private static function suburb(Referral $one): string
    {
        return trim("{$one->suburb} {$one->postcode}");
    }
}
