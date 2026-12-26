<?php

declare(strict_types=1);

namespace App\Platform\Samples;

use App\Models\User;
use App\Platform\Modules\Module;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Fills a test server with made-up people, homes, questions and visits. Never a live one. */
final class MakeSamples extends Command
{
    protected $signature = 'platform:samples';

    protected $description = 'Fill a test server with made-up people and homes, one login for each role';

    public function handle(ModuleRegistry $modules): int
    {
        if (! in_array(config('app.env'), ['staging', 'local', 'testing'], true)) {
            $this->error('This is for a test server only. Nothing was changed.');

            return self::FAILURE;
        }

        if (User::query()->where('email', 'agent'.Cast::DOMAIN)->exists()) {
            $this->info('The samples are here already.');
        } else {
            $this->info('Making the samples. This takes a minute or two.');
            StockPhoto::forget();
            $cast = new Cast;
            $makers = array_values(array_filter(array_map(fn (Module $module): ?ProvidesSamples => $module->samples() === null ? null : app($module->samples()), $modules->all())));
            usort($makers, fn (ProvidesSamples $a, ProvidesSamples $b): int => $a->order() <=> $b->order());
            DB::transaction(fn () => array_walk($makers, fn (ProvidesSamples $one) => $one->samples($cast)));
            StockPhoto::forget();
        }

        $this->table(['Role', 'Email'], array_map(fn (string $role, string $email): array => [$role, $email], array_keys(Cast::logins()), Cast::logins()));
        $this->line('The code is always 123456. Sign in at '.route('login'));

        return self::SUCCESS;
    }
}
