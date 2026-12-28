<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use Illuminate\Console\Command;

final class Settle extends Command
{
    protected $signature = 'referrals:settle';

    protected $description = 'Write seller invoices that waited, and make seller bonuses ready after their waiting days';

    public function handle(Bonuses $bonuses): int
    {
        $this->info($bonuses->settle().' looked at.');

        return self::SUCCESS;
    }
}
