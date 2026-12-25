<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use Illuminate\Console\Command;

final class MomentsClock extends Command
{
    protected $signature = 'moments:day';

    protected $description = 'Find first open homes, auctions, homes that many people saved, goals and months';

    public function handle(Finder $finder): int
    {
        $this->info("{$finder->day()} moments.");

        return self::SUCCESS;
    }
}
