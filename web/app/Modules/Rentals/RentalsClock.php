<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use Illuminate\Console\Command;

final class RentalsClock extends Command
{
    protected $signature = 'rentals:clock';

    protected $description = 'Delete forms and papers of renters that nobody needs any more';

    public function handle(Desk $desk): int
    {
        $this->info("{$desk->sweep()} applications wiped.");

        return self::SUCCESS;
    }
}
