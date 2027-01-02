<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Ledger\Contracts\Explains;
use App\Modules\Ledger\Contracts\Reason;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Says what a bonus in a wallet was for: SRB for a seller who was sent to an agent, TRB for the owner of a commercial property. */
final readonly class BonusReasons implements Explains
{
    public function __construct(private Receipts $receipts) {}

    public function reasons(int $userId, array $topics): array
    {
        $ids = array_map(fn (string $topic): int => (int) Str::after($topic, ':'), array_filter($topics, fn (string $topic): bool => str_starts_with($topic, 'seller-bonus:')));

        if ($ids === []) {
            return [];
        }

        $rows = DB::table('seller_bonus_parts')->join('seller_bonuses', 'seller_bonuses.id', '=', 'seller_bonus_id')->where('user_id', $userId)->where('cents', '>', 0)->whereIn('seller_bonus_id', $ids)->orderBy('level')->get(['seller_bonuses.id', 'bill_id', 'divided', 'level', 'share', 'cents', 'kind']);
        $numbers = $this->receipts->numbers(array_values($rows->map(fn (object $one): int => (int) $one->bill_id)->unique()->all()));
        $all = [];

        foreach ($rows as $one) {
            $all["seller-bonus:{$one->id}"][] = new Reason($one->kind === 'seller' ? Reason::SELLER : Reason::TENANT, (int) $one->level, (int) $one->share, (int) $one->divided, $numbers[(int) $one->bill_id] ?? '', (int) $one->cents);
        }

        return $all;
    }
}
