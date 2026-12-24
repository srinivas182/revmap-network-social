<?php

declare(strict_types=1);

namespace App\Modules\People;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class Leavers extends Command
{
    protected $signature = 'people:leavers';

    protected $description = 'End the access of people whose last day has passed';

    public function handle(Team $team): int
    {
        $today = CarbonImmutable::now('Australia/Melbourne')->toDateString();
        Membership::query()->with('user')->where('status', '<>', 'ended')->where('leaves_on', '<', $today)->each(fn (Membership $one) => $team->leave($one, "Their last day was {$one->leaves_on?->format('j F Y')}", $one->heir_id, null));

        return self::SUCCESS;
    }
}
