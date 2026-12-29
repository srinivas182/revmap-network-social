<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Modules\Payouts\Contracts\BankDetails;

final class BankCard implements BankDetails
{
    public function of(int $userId): ?array
    {
        $profile = Profile::query()->where('user_id', $userId)->first();

        return $profile === null ? null : ['status' => (string) $profile->status, 'end' => (string) $profile->bank_end, 'reason' => $profile->reason];
    }
}
