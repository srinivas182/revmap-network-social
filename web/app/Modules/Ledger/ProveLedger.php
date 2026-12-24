<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

final class ProveLedger extends Command
{
    protected $signature = 'ledger:prove';

    protected $description = 'Read every posting again, and check that nothing was changed and all of it balances';

    public function handle(Books $books): int
    {
        $found = $books->prove();
        Cache::forever('ledger.proof', ['at' => now()->toIso8601String(), ...$found]);

        if ($found['problems'] !== []) {
            report(new RuntimeException('The ledger is not right: '.implode(' ', $found['problems'])));
            $this->error(implode("\n", $found['problems']));

            return self::FAILURE;
        }

        $this->info("{$found['postings']} postings. All of them balance, and none was changed.");

        return self::SUCCESS;
    }
}
