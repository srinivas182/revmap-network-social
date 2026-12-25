<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Assistant\Contracts\CreditGifts;
use Illuminate\Support\Facades\DB;

final readonly class Gifts implements CreditGifts
{
    public function __construct(private Credits $credits) {}

    public function give(User $user, ?int $agencyId, int $credits, string $note): void
    {
        $this->credits->add($this->credits->purse($user, $agencyId), $credits, $note, $user);
    }

    public function mayGive(User $user): int
    {
        return (int) Purse::query()->where('user_id', $user->id)->value('extra');
    }

    public function pass(User $from, User $to, ?int $toAgency, int $credits, string $toName): bool
    {
        $target = $this->credits->purse($to, $toAgency);

        return DB::transaction(function () use ($from, $target, $credits, $toName): bool {
            $mine = Purse::query()->where('user_id', $from->id)->lockForUpdate()->first();

            if ($mine === null || $credits < 1 || $mine->extra < $credits || $mine->id === $target->id) {
                return false;
            }

            $this->credits->add($mine, -$credits, "Given to {$toName}", $from);
            $this->credits->add($target, $credits, "Given by {$from->name}", $from);

            return true;
        });
    }
}
