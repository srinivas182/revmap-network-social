<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Sellers\Contracts\OwnerCards;
use Illuminate\Support\Facades\DB;

/** Opens the record of a home for its owner. Nobody else gets one from here, also nobody at SRE. */
final readonly class Desk
{
    public function __construct(private OwnerCards $cards) {}

    /** @return array{Record, array{id: int, address: string, facts: array<string, mixed>, listing: int|null, isFixed: bool, isForOther: bool}} */
    public function open(User $user, int $cardId): array
    {
        $card = $this->cards->find($user, $cardId) ?? abort(404);

        return [$this->record($user, $card)->load(['rooms', 'photos', 'things.helper']), $card];
    }

    /** @param array{id: int, facts: array<string, mixed>} $card */
    private function record(User $user, array $card): Record
    {
        return Record::query()->where(['card_id' => $card['id'], 'user_id' => $user->id])->first() ?? DB::transaction(function () use ($user, $card): Record {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["record.{$card['id']}"]);
            $record = Record::query()->firstOrCreate(['card_id' => $card['id']], ['user_id' => $user->id, 'plan' => $card['facts']['hope'] === null ? 'keep' : 'sell']);

            if ($record->wasRecentlyCreated && $card['facts']['kind'] !== 'land') {
                foreach ($card['facts']['kind'] === 'commercial' ? Lists::SHOP : Lists::first($card['facts']['beds'], $card['facts']['baths']) as $at => [$kind, $name]) {
                    $record->rooms()->create(['kind' => $kind, 'name' => $name, 'position' => $at]);
                }
            }

            return $record;
        });
    }
}
