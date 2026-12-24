<?php

declare(strict_types=1);

namespace App\Platform\Modules;

use InvalidArgumentException;

/** Finds every module under app/Modules by its folder name. */
final class ModuleRegistry
{
    /** @var array<string, Module>|null */
    private ?array $modules = null;

    public function __construct(
        private readonly string $directory,
        private readonly string $namespace = 'App\\Modules',
    ) {}

    /** @return array<string, Module> keyed by module key */
    public function all(): array
    {
        return $this->modules ??= $this->discover();
    }

    public function get(string $key): Module
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("There is no module called [{$key}].");
    }

    /** @return array<string, Module> */
    private function discover(): array
    {
        $modules = [];

        foreach (glob($this->directory.'/*', GLOB_ONLYDIR) ?: [] as $folder) {
            $name = basename($folder);
            $class = "{$this->namespace}\\{$name}\\{$name}Module";

            if (! class_exists($class) || ! is_subclass_of($class, Module::class)) {
                continue;
            }

            $module = new $class;

            if (isset($modules[$module->key()])) {
                throw new InvalidArgumentException("Two modules use the key [{$module->key()}].");
            }

            $modules[$module->key()] = $module;
        }

        ksort($modules);

        return $modules;
    }
}
