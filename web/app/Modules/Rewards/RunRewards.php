<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use Illuminate\Console\Command;

final class RunRewards extends Command
{
    protected $signature = 'rewards:run {--all : also look at every old payment}';

    protected $description = 'Divide the rewards that are due, check them, and tell people';

    public function handle(Engine $engine, Books $books, Gifts $gifts): int
    {
        $this->info($engine->run().' rewards were due.');
        $this->info($gifts->look().' sellers were asked for a community group.');

        $this->option('all') && $this->info($engine->grow().' bonuses grew.');

        // Payments from before the ledger, and anything that was missed. Nothing is written when all is right.
        $late = 0;

        foreach (Source::query()->where('updated_at', '<', now()->subMinute())->when(! $this->option('all'), fn ($query) => $query->where('updated_at', '>', now()->subDays(3)))->lazyById(200) as $source) {
            $books->post($source, 'first', 'Brought into the books') && $late++;
        }

        $late > 0 && $this->warn("{$late} payments were not in the ledger yet.");

        return self::SUCCESS;
    }
}
