<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;

/** The lists of leads: what a member sent, and what came to an agent. */
final readonly class Rows
{
    private const MOST = 300;

    public function __construct(private Values $values, private Bonuses $bonuses, private AgencyDirectory $agencies) {}

    /** @return list<array<string, mixed>> what this member sent, with drafts, the newest first */
    public function sent(User $user, ?Kind $kind): array
    {
        $all = Referral::query()->where('user_id', $user->id)->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))->with(['agent:id,name', 'wish:id,name'])->latest('id')->limit(self::MOST)->get();
        $last = DB::table('referral_answers')->whereIn('referral_id', $all->modelKeys())->orderBy('id')->get()->keyBy('referral_id');

        return array_values($all->map(function (Referral $one) use ($last): array {
            $isDraft = isset(Referral::UNSENT[$one->step]);
            // The agent said no, or nothing. The member chooses the next one, and then it waits again.
            $said = $one->step === 'new' ? ($last[$one->id] ?? null) : null;
            $state = $said !== null && ($one->wish_id === null || $one->wish_id === (int) $said->agent_id) ? $said->answer : $one->state();

            return [...$this->facts($one), 'name' => $one->name, 'place' => $one->place(), 'phone' => $one->phone, 'email' => $one->email, 'words' => $one->words, 'state' => $isDraft ? 'pending' : $state, 'submitted' => ! $isDraft, 'step' => $one->step,
                'agent' => ($one->agent->name ?? $one->wish->name ?? $one->invited['name'] ?? null), 'invited' => $one->invited !== null && $one->wish_id === null, 'mayChoose' => $one->step === 'new', 'why' => $one->step === 'lost' ? $one->ended_why : null, 'at' => $one->created_at->toIso8601String()];
        })->all());
    }

    /**
     * What came to this agent. Before a yes: a first name, the suburb, and what the person wants. No number, no street.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(User $agent, ?Kind $kind): array
    {
        $of = fn () => Referral::query()->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))->with('user:id,name,share_code');
        $all = $of()->where('agent_id', $agent->id)->latest('id')->limit(self::MOST)->get();
        $bills = DB::table('seller_bonuses')->whereIn('referral_id', $all->modelKeys())->whereIn('status', ['billed', 'paid'])->get(['referral_id', 'status', 'amount'])->keyBy('referral_id');
        $names = $this->agencies->names(array_values(array_unique(array_filter($all->pluck('agency_id')->all()))));
        $now = $all->map(function (Referral $one) use ($bills, $names): array {
            $isOpen = $one->step !== 'offered';

            return [...$this->facts($one), 'name' => $isOpen ? $one->name : self::first($one), 'place' => $isOpen ? $one->place() : self::suburb($one), 'phone' => $isOpen ? $one->phone : null, 'email' => $isOpen ? $one->email : null, 'words' => $isOpen ? $one->words : null, 'state' => $one->state(), 'step' => $one->step, 'from' => self::from($one),
                'until' => $isOpen ? null : $one->offered_at?->addDays(app(Desk::class)->days())->toIso8601String(), 'lead' => $one->lead_id, 'rate' => $one->rate === null ? null : Bonuses::percent($one->rate), 'fee' => $one->fee, 'payer' => $one->agency_id === null ? null : ($names[$one->agency_id] ?? null), 'bill' => isset($bills[$one->id]) ? ['cents' => (int) $bills[$one->id]->amount, 'isPaid' => $bills[$one->id]->status === 'paid'] : null, 'at' => ($one->offered_at ?? $one->created_at)->toIso8601String()];
        });
        $gone = DB::table('referral_answers')->where('agent_id', $agent->id)->orderByDesc('id')->limit(100)->get()->keyBy('referral_id');
        $was = $of()->whereKey($gone->keys())->where(fn ($any) => $any->whereNull('agent_id')->orWhere('agent_id', '<>', $agent->id))->get()->map(fn (Referral $one): array => [
            ...$this->facts($one), 'lines' => [], 'home' => null, 'name' => self::first($one), 'place' => self::suburb($one), 'phone' => null, 'email' => null, 'words' => null, 'state' => $gone[$one->id]->answer, 'step' => 'gone', 'from' => self::from($one), 'until' => null, 'lead' => null, 'rate' => null, 'fee' => null, 'payer' => null, 'bill' => null, 'at' => $gone[$one->id]->created_at,
        ]);

        return [...$now->values()->all(), ...$was->values()->all()];
    }

    /**
     * What an agent pays: a part of the sold price for a seller, and one week of rent for a commercial property that is let.
     *
     * @return array{rate: string|null, agreed: bool, least: float, most: float, week: bool}
     */
    public function costs(User $agent): array
    {
        $value = $this->values->of($agent->id);

        return ['rate' => $this->bonuses->isOn() ? Bonuses::percent($value['rate']) : null, 'agreed' => $value['agreed'], 'least' => $value['least'] / 100, 'most' => Values::MOST / 100, 'week' => $this->bonuses->forTenants()];
    }

    /** @return array<string, mixed> */
    private function facts(Referral $one): array
    {
        return ['id' => $one->id, 'code' => $one->code(), 'type' => $one->kind->value, 'kind' => $one->kind->label(), 'toSre' => $one->kind->goesToSre(), 'home' => $one->home_words, 'lines' => Details::lines($one->kind, $one->details), 'proved' => $one->proved_at !== null, 'listing' => $one->listing_id];
    }

    /**
     * Who made the lead. An agent sees the first name, the role and the member code. SRE sees the whole name.
     *
     * @return array{name: string, role: string, code: string|null}
     */
    public static function from(Referral $one): array
    {
        return ['name' => $one->user?->firstName() ?? 'Someone who left', 'role' => Role::tryFrom($one->role)?->label() ?? '', 'code' => $one->user?->share_code];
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
