<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Console\Command;
use RuntimeException;

final class LoadSchools extends Command
{
    protected $signature = 'places:load-schools {file : The school list from ACARA, saved as CSV}';

    protected $description = 'Load the list of all schools';

    public function handle(SchoolList $list): int
    {
        try {
            $this->info(number_format($list->load((string) $this->argument('file'))).' schools.');
        } catch (RuntimeException $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
