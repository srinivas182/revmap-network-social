<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class MoveCommand extends Command
{
    protected $signature = 'platform:move {--real : Keep the result. Without this it is a practice}';

    protected $description = 'Bring members, agencies and homes from the old website';

    public function handle(OldSite $old, Move $move): int
    {
        if (! $old->isThere()) {
            $this->error('Set OLD_DB_HOST and the other OLD_DB settings first. Use a user that may only read.');

            return self::FAILURE;
        }

        $isReal = (bool) $this->option('real');

        if ($isReal && DB::table('launch_moves')->where(['is_real' => false, 'ok' => true])->count() < 2) {
            $this->error('Practise twice first: php artisan platform:move');

            return self::FAILURE;
        }

        $report = $move->run($isReal);
        $this->table(['', 'On the old site', 'Moved', 'Already here', 'Left behind'], array_map(fn (string $kind, array $one): array => [$kind, ...array_values($one)], array_keys($report['counts']), $report['counts']));

        foreach ($report['problems'] as $why => $times) {
            $this->line("  {$times} x {$why}");
        }

        $this->line($isReal ? 'Done. Nobody got an email yet.' : 'This was a practice. Nothing was kept.');

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
