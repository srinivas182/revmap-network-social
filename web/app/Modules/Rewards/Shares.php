<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Rewards\Contracts\GivenAway;
use Illuminate\Database\Eloquent\Builder;

final class Shares implements GivenAway
{
    public function forHome(int $listingId): int
    {
        return (int) Reward::query()->whereIn('status', ['waiting', 'check', 'ready'])->whereHas('source', fn (Builder $one) => $one->where(['kind' => 'listing', 'subject_id' => $listingId]))->get(['amount', 'back'])->sum(fn (Reward $one): int => $one->left());
    }
}
