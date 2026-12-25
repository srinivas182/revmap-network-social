<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Modules\Listings\Contracts\PublicHomes;
use Illuminate\Console\Command;

final class MarketClock extends Command
{
    protected $signature = 'market:clock {--own : Read all homes that sold on Social Real Estate again}';

    protected $description = 'Try our price ranges on homes that sold, and write down how close they were';

    public function handle(Accuracy $accuracy, OwnSales $sales, PublicHomes $homes): int
    {
        if ($this->option('own')) {
            for ($after = 0; ($ids = $homes->after($after, 500)) !== []; $after = max($ids)) {
                array_map($sales->refresh(...), $ids);
            }
        }

        $this->info(number_format($accuracy->test()).' homes tried.');

        return self::SUCCESS;
    }
}
