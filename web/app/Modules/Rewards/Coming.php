<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Ledger\Contracts\ComingMoney;

final readonly class Coming implements ComingMoney
{
    public function __construct(private RewardReasons $reasons) {}

    public function for(int $userId): array
    {
        $all = Reward::query()->with('source')->where('user_id', $userId)->whereIn('status', ['waiting', 'check'])->orderByRaw("status = 'check', ready_on asc nulls last")->orderBy('id')->limit(50)->get();
        $why = $this->reasons->reasons($userId, array_values($all->map(fn (Reward $one): string => "source:{$one->source_id}")->unique()->all()));

        return array_values($all
            ->map(fn (Reward $one): array => ['title' => Books::words($one, $one->source), 'about' => collect($why["source:{$one->source_id}"] ?? [])->firstWhere('level', $one->who->level())?->words() ?? 'Paid '.$one->source->paid_at->setTimezone('Australia/Melbourne')->format('j M'), 'cents' => $one->left(), 'on' => $one->status === 'waiting' ? $one->ready_on?->toIso8601String() : null, 'isHeld' => $one->status === 'check'])->all());
    }
}
