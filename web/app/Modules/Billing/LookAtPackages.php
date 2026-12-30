<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Console\Command;

final class LookAtPackages extends Command
{
    protected $signature = 'billing:packages';

    protected $description = 'Tell owners when their package ends, and end the ones that are over';

    public function handle(Again $again, DayRate $rate): int
    {
        $this->info($again->look().' ended.');
        $this->info($rate->again().' got money back for unused days.');

        return self::SUCCESS;
    }
}
