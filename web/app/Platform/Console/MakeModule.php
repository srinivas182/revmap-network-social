<?php

declare(strict_types=1);

namespace App\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

final class MakeModule extends Command
{
    protected $signature = 'make:module {name : Such as Inspections}
        {--path= : Folder to create it in; used by tests}';

    protected $description = 'Create a new module with its own folder, page, switch and test';

    public function handle(Filesystem $files): int
    {
        $name = Str::studly((string) $this->argument('name'));

        if (preg_match('/^[A-Z][A-Za-z]{2,39}$/', $name) !== 1) {
            $this->error('Use letters only, such as Inspections.');

            return self::FAILURE;
        }

        $folder = ($this->option('path') ?: app_path('Modules')).'/'.$name;

        if ($files->exists($folder)) {
            $this->error("The module {$name} already exists.");

            return self::FAILURE;
        }

        $words = ['{{ name }}' => $name, '{{ key }}' => Str::kebab($name), '{{ title }}' => Str::ucfirst(Str::lower(Str::headline($name)))];

        foreach (['Module.stub' => "{$name}Module.php", 'routes.stub' => 'routes.php', 'Test.stub' => "Tests/{$name}ModuleTest.php"] as $stub => $target) {
            $files->ensureDirectoryExists(dirname("{$folder}/{$target}"));
            $files->put("{$folder}/{$target}", strtr($files->get(base_path("stubs/module/{$stub}")), $words));
        }

        $files->ensureDirectoryExists("{$folder}/Database/Migrations");
        $files->put("{$folder}/Database/Migrations/.gitkeep", '');

        $this->info("Created the module {$name}. It is off until you switch it on in Admin.");

        return self::SUCCESS;
    }
}
