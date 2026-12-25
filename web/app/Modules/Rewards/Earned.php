<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Rewards\Contracts\Earnings;

final class Earned implements Earnings
{
    public function of(int $userId): array
    {
        return array_values(Reward::query()->with('source')->where('user_id', $userId)->whereIn('status', ['waiting', 'check', 'ready'])->orderByDesc('id')->get()->map(fn (Reward $one): array => [
            'home' => $one->source->kind === 'listing' ? $one->source->subject_id : null, 'customer' => $one->source->user_id, 'who' => $one->who->value, 'isReady' => $one->status === 'ready', 'cents' => $one->left(), 'words' => Books::words($one, $one->source), 'at' => $one->source->paid_at->toIso8601String(),
        ])->all());
    }
}
