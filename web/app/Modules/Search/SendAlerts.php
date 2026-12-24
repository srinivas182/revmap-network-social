<?php

declare(strict_types=1);

namespace App\Modules\Search;

use Illuminate\Console\Command;

final class SendAlerts extends Command
{
    protected $signature = 'search:alerts {often : instant, daily or weekly}';

    protected $description = 'Email new homes to people who saved a search';

    public function handle(Alerts $alerts): int
    {
        $this->info($alerts->send((string) $this->argument('often')).' emails.');

        return self::SUCCESS;
    }
}
