<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

/** The percentage of the sold price that an agent pays for a seller. SRE sets the lowest for each agent, and the agent may go higher. */
final readonly class Values
{
    /** 5% of the sold price. */
    public const MOST = 500;

    public function __construct(private Settings $settings) {}

    /** @return array{least: int, rate: int, own: bool, agreed: bool} own: SRE set a lowest for this agent alone. agreed: the agent saved it once, so nobody asks again */
    public function of(int $agentId): array
    {
        return $this->all([$agentId])[$agentId];
    }

    /**
     * @param  list<int>  $agentIds
     * @return array<int, array{least: int, rate: int, own: bool, agreed: bool}>
     */
    public function all(array $agentIds): array
    {
        $usual = (int) $this->settings->get('referrals.least');
        $found = DB::table('referral_values')->whereIn('user_id', $agentIds)->get()->keyBy('user_id');

        return array_combine($agentIds, array_map(function (int $id) use ($usual, $found): array {
            $least = (int) ($found[$id]->least ?? $usual);

            // A higher lowest lifts an agent who was below it.
            return ['least' => $least, 'rate' => max($least, (int) ($found[$id]->rate ?? 0)), 'own' => ($found[$id]->least ?? null) !== null, 'agreed' => ($found[$id]->rate ?? null) !== null && (int) $found[$id]->rate >= $least];
        }, $agentIds));
    }

    public function least(int $agentId, ?int $least): void
    {
        DB::table('referral_values')->updateOrInsert(['user_id' => $agentId], fn (bool $isThere): array => ['least' => $least, 'updated_at' => now(), ...($isThere ? [] : ['created_at' => now()])]);
    }

    public function rate(int $agentId, int $rate): void
    {
        DB::table('referral_values')->updateOrInsert(['user_id' => $agentId], fn (bool $isThere): array => ['rate' => $rate, 'updated_at' => now(), ...($isThere ? [] : ['created_at' => now()])]);
    }
}
