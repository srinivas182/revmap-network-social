<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use Illuminate\Console\Command;

final class Expire extends Command
{
    protected $signature = 'referrals:expire';

    protected $description = 'Take back leads that an agent did not answer in time';

    public function handle(Desk $desk): int
    {
        $total = 0;

        foreach (Referral::query()->with('agent')->where('step', 'offered')->where('offered_at', '<=', now()->subDays($desk->days()))->limit(500)->get() as $one) {
            $total += $desk->late($one) ? 1 : 0;
        }

        // An agent whom a member invited has joined with the same email.
        Referral::query()->where('step', 'new')->whereNull('wish_id')->whereNotNull('invited')->limit(500)->get()->each($desk->joined(...));

        $this->info("{$total} leads went back.");

        return self::SUCCESS;
    }
}
