<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Console\Command;
use RuntimeException;

final class LoadPlaces extends Command
{
    protected $signature = 'places:load {file : The GNAF_CORE.psv file} {--state=* : Only these states, such as VIC}';

    protected $description = 'Load addresses and suburbs from G-NAF Core';

    public function handle(AddressLoader $loader): int
    {
        try {
            $this->info($loader->load((string) $this->argument('file'), array_values(array_map(strval(...), (array) $this->option('state')))));
        } catch (RuntimeException $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
