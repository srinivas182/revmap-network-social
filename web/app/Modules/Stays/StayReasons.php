<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Ledger\Contracts\Explains;
use App\Modules\Ledger\Contracts\Reason;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Says which invoice of a stay some money in a wallet came from. */
final readonly class StayReasons implements Explains
{
    public function __construct(private Receipts $receipts) {}

    public function reasons(int $userId, array $topics): array
    {
        $ids = array_map(fn (string $topic): int => (int) Str::after($topic, ':'), array_filter($topics, fn (string $topic): bool => str_starts_with($topic, 'stay:')));

        if ($ids === []) {
            return [];
        }

        $rows = DB::table('stay_parts')->join('stay_payments', 'stay_payments.id', '=', 'stay_payment_id')->where('user_id', $userId)->where('cents', '>', 0)->whereIn('stay_payment_id', $ids)->orderBy('level')->get(['stay_payments.id', 'bill_id', 'divided', 'level', 'share', 'cents']);
        $numbers = $this->receipts->numbers(array_values($rows->map(fn (object $one): int => (int) $one->bill_id)->unique()->all()));
        $all = [];

        foreach ($rows as $one) {
            $all["stay:{$one->id}"][] = new Reason('Introduction, stay', (int) $one->level, (int) $one->share, (int) $one->divided, $numbers[(int) $one->bill_id] ?? '', (int) $one->cents);
        }

        return $all;
    }
}
