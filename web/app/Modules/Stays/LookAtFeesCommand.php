<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Illuminate\Console\Command;

final class LookAtFeesCommand extends Command
{
    protected $signature = 'stays:fees';

    protected $description = 'Take, remind and hide: the monthly fee of stays, and the end of a better place';

    public function handle(Fees $fees, Shares $shares): int
    {
        $this->info("{$fees->look()} homes looked at, {$shares->settle()} payments ready.");

        return self::SUCCESS;
    }
}
