<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use Illuminate\Console\Command;

final class BoostsClock extends Command
{
    protected $signature = 'boosts:clock';

    protected $description = 'Open homes on time, tell members and write down what boosts did';

    public function handle(Early $early, Shop $shop): int
    {
        $this->info("{$early->tick()} homes moved on, {$shop->tick()} results sent.");

        return self::SUCCESS;
    }
}
