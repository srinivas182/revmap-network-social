<?php

declare(strict_types=1);

namespace App\Modules\Scale;

use App\Platform\Modules\ModuleRegistry;
use App\Platform\Speed\Measure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Times search and feeds on a database of invented homes, and writes what it found to a file. */
final class LoadTest extends Command
{
    protected $signature = 'platform:load-test {--only= : One module, such as search} {--place=Test computer : Where this runs} {--out= : Write the result to this file}';

    protected $description = 'Time search and feeds on a load test database';

    public function handle(ModuleRegistry $modules, Container $container): int
    {
        if (! str_ends_with(DB::connection()->getDatabaseName(), '_load')) {
            $this->error('This works only on a database whose name ends in _load.');

            return self::FAILURE;
        }

        $all = [];

        foreach ($modules->all() as $module) {
            $class = $module->speed();

            if ($class !== null && in_array($this->option('only'), [null, $module->key()], true)) {
                array_push($all, ...$container->make($class)->measure());
            }
        }

        if ($all === []) {
            $this->error('Nothing was timed.');

            return self::FAILURE;
        }

        $this->table(['', 'First', 'Usual', 'Target', ''], array_map(fn (Measure $one): array => [$one->name, "{$one->first} {$one->unit}", "{$one->usual} {$one->unit}", "{$one->target} {$one->unit}", $one->isGood() ? 'good' : 'TOO SLOW'], $all));
        $out = $this->option('out');
        $out === null || File::put($out, json_encode(['kind' => Kind::Speed->value, 'place' => $this->option('place'), 'homes' => DB::table('search_homes')->count(), 'people' => null, 'done_at' => now()->toIso8601String(), 'results' => array_map(fn (Measure $one): array => $one->toArray(), $all)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        return array_filter($all, fn (Measure $one): bool => ! $one->isGood()) === [] ? self::SUCCESS : self::FAILURE;
    }
}
