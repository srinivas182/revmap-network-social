<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use Illuminate\Console\Command;

/** The name and number of somebody who never made an account are not kept for ever. */
final class Forget extends Command
{
    protected $signature = 'referrals:forget';

    protected $description = 'Remove the personal details of referrals that ended a year ago';

    public function handle(): int
    {
        $total = Referral::query()->whereNull('cleared_at')->where(fn ($any) => $any->where('ended_at', '<', now()->subYear())->orWhere('created_at', '<', now()->subYears(2)))
            ->toBase()->update(['name' => 'Someone', 'email' => null, 'phone' => null, 'street' => null, 'words' => null, 'details' => null, 'home_words' => null, 'cleared_at' => now(), 'updated_at' => now()]);
        // A draft that nobody finished holds details of somebody who was never asked.
        Referral::query()->whereIn('step', array_keys(Referral::UNSENT))->where('updated_at', '<', now()->subDays(30))->delete();
        $this->info("{$total} cleared.");

        return self::SUCCESS;
    }
}
