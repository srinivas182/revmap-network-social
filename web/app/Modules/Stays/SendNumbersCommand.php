<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Illuminate\Console\Command;

final class SendNumbersCommand extends Command
{
    protected $signature = 'stays:numbers';

    protected $description = 'Tell each owner of a stay what the last month brought';

    public function handle(Numbers $numbers): int
    {
        $this->info("{$numbers->send()} owners.");

        return self::SUCCESS;
    }
}
