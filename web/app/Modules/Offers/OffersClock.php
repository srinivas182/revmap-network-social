<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Illuminate\Console\Command;

final class OffersClock extends Command
{
    protected $signature = 'offers:clock';

    protected $description = 'Close offers on time and tell everyone';

    public function handle(Deal $deal): int
    {
        $this->info("{$deal->tick()} closed.");

        return self::SUCCESS;
    }
}
