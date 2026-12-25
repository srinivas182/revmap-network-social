<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use Illuminate\Console\Command;

final class FollowFixes extends Command
{
    protected $signature = 'ideas:follow';

    protected $description = 'See which fixes went live, watch them, and thank people when they hold';

    public function handle(Fixes $fixes, WorkPack $packs): int
    {
        $new = $fixes->arrive();
        $done = $fixes->watch();
        $packs->tidy();
        $this->info("{$new} new, {$done['live']} thanked, {$done['back']} came back.");

        return self::SUCCESS;
    }
}
