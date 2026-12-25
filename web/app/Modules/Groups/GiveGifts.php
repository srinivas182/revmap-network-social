<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use Illuminate\Console\Command;

final class GiveGifts extends Command
{
    protected $signature = 'groups:gifts';

    protected $description = 'Give groups their sum for homes that were sold';

    public function handle(Gifts $gifts): int
    {
        $this->info("{$gifts->run()} done.");

        return self::SUCCESS;
    }
}
