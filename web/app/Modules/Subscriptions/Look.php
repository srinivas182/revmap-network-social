<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use Illuminate\Console\Command;

final class Look extends Command
{
    protected $signature = 'subscriptions:look';

    protected $description = 'Remind, renew and end subscriptions, and make their shares ready';

    public function handle(Subscriptions $subscriptions, Shares $shares): int
    {
        $this->info("{$subscriptions->look()} looked at, {$shares->settle()} settled.");

        return self::SUCCESS;
    }
}
