<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Console\Command;

final class ForgetPlaceFiles extends Command
{
    protected $signature = 'places:tidy';

    protected $description = 'Go on with an address file that was cut off, and throw away one that was never finished';

    public function handle(): int
    {
        PlaceFile::query()->where('status', 'sending')->where('updated_at', '<', now()->subDays(3))->get()->each(fn (PlaceFile $one) => $one->stop('failed', 'It was not finished in three days, so we threw it away.'));

        // Cut off in the middle, such as by a new version of the site: read it again. Every address is saved by its own number, so none comes twice.
        PlaceFile::query()->where('status', 'reading')->where('updated_at', '<', now()->subMinutes(ReadPlaceFile::QUIET))->get()->each(function (PlaceFile $one): void {
            is_file($one->path()) ? ReadPlaceFile::dispatch($one->id) : $one->stop('failed', 'The file is not here any more. Please send it again.');
        });

        return self::SUCCESS;
    }
}
