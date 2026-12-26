<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use Illuminate\Console\Command;

/** Someone from a lead goes when their time is over and nobody wrote a note since. */
final class Forget extends Command
{
    protected $signature = 'contacts:forget';

    protected $description = 'Remove people from old leads from the address books';

    public function handle(): int
    {
        Contact::query()->whereNotNull('until')->where('until', '<', now())->toBase()->delete();

        return self::SUCCESS;
    }
}
