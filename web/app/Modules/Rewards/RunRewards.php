<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use Illuminate\Console\Command;

final class RunRewards extends Command
{
    protected $signature = 'rewards:run';

    protected $description = 'Divide the rewards that are due, check them, and tell people';

    public function handle(Engine $engine): int
    {
        $this->info($engine->run().' rewards were due.');

        return self::SUCCESS;
    }
}
