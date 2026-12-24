<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Debts;
use Illuminate\Database\Eloquent\Builder;

final class Owed implements Debts
{
    public function of(User $user): int
    {
        return (int) Bill::query()->whereIn('payer_id', Payer::query()->where('user_id', $user->id)->select('id'))->whereIn('status', Bill::OWED)->sum('total')
            + (int) FeePart::query()->where('status', 'waiting')->whereHas('plan', fn (Builder $plan) => $plan->whereIn('payer_id', Payer::query()->where('user_id', $user->id)->select('id')))->sum('amount');
    }
}
