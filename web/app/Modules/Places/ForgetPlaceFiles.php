<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Console\Command;

final class ForgetPlaceFiles extends Command
{
    protected $signature = 'places:tidy';

    protected $description = 'Throw away an address file that was never finished';

    public function handle(): int
    {
        PlaceFile::query()->where('status', 'sending')->where('updated_at', '<', now()->subDays(3))->get()->each(fn (PlaceFile $one) => $one->stop('failed', 'It was not finished in three days, so we threw it away.'));

        return self::SUCCESS;
    }
}
