<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Ledger\Contracts\ComingMoney;

final class Coming implements ComingMoney
{
    public function for(int $userId): array
    {
        return array_values(Reward::query()->with('source')->where('user_id', $userId)->whereIn('status', ['waiting', 'check'])->orderByRaw("status = 'check', ready_on asc nulls last")->orderBy('id')->limit(50)->get()
            ->map(fn (Reward $one): array => ['title' => Books::words($one, $one->source), 'about' => 'Paid '.$one->source->paid_at->setTimezone('Australia/Melbourne')->format('j M'), 'cents' => $one->left(), 'on' => $one->status === 'waiting' ? $one->ready_on?->toIso8601String() : null, 'isHeld' => $one->status === 'check'])->all());
    }
}
