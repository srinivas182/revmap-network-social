<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Ledger\Contracts\Explains;
use App\Modules\Ledger\Contracts\Reason;
use Illuminate\Support\Str;

/** Says what a reward in a wallet was for: Introduction with its level, or Marketing. */
final readonly class RewardReasons implements Explains
{
    public function __construct(private Receipts $receipts) {}

    public function reasons(int $userId, array $topics): array
    {
        $ids = array_map(fn (string $topic): int => (int) Str::after($topic, ':'), array_filter($topics, fn (string $topic): bool => str_starts_with($topic, 'source:')));

        if ($ids === []) {
            return [];
        }

        $sources = Source::query()->with('rewards')->whereKey(array_values($ids))->get();
        $numbers = $this->receipts->numbers(array_values($sources->map(fn (Source $one): int => $one->bill_id)->all()));
        $all = [];

        foreach ($sources as $source) {
            // The part for the listing and the part for the days are one part for the member.
            $mine = $source->rewards->filter(fn (Reward $one): bool => $one->user_id === $userId && $one->status !== 'cancelled')->groupBy(fn (Reward $one): string => $one->who->value);
            $full = $source->full();
            $all["source:{$source->id}"] = array_values($mine->map(fn ($some, string $who): Reason => new Reason(Who::from($who) === Who::Sharer ? Reason::MARKETING : Reason::INTRODUCTION, Who::from($who)->level(), $full === 0 ? 0 : (int) round($some->sum('amount') * 10000 / $full), $full, $numbers[$source->bill_id] ?? '', (int) $some->sum(fn (Reward $one): int => $one->left())))->all());
        }

        return $all;
    }
}
