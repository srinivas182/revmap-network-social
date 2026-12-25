<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Console\Command;

final class Look extends Command
{
    protected $signature = 'shield:look {--practice : Make up an attack first}';

    protected $description = 'Look for attacks in the security log, and tell the team';

    public function handle(Guard $guard, Drill $drill, Features $features): int
    {
        if ($this->option('practice')) {
            $drill->run();
        }

        $features->audience('module.shield') === Audience::Off ? $this->line('Security watch is off.') : $this->info($guard->look().' new alerts.');

        return self::SUCCESS;
    }
}
