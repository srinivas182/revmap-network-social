<?php

declare(strict_types=1);

namespace App\Platform\Settings;

use App\Platform\Audit\Audit;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Settings
{
    private const CACHE_KEY = 'platform.settings';

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly Cache $cache,
        private readonly Audit $audit,
    ) {}

    public function definition(string $key): SettingDefinition
    {
        foreach ($this->modules->all() as $module) {
            foreach ($module->settings() as $setting) {
                if ($setting->key === $key) {
                    return $setting;
                }
            }
        }

        throw new InvalidArgumentException("There is no setting called [{$key}].");
    }

    public function get(string $key): string|int|bool|null
    {
        $definition = $this->definition($key);
        $saved = $this->saved();

        return array_key_exists($key, $saved)
            ? $definition->cast(json_decode($saved[$key], true))
            : $definition->default;
    }

    public function set(string $key, mixed $value, string $reason): void
    {
        $before = $this->get($key);
        $after = $this->definition($key)->cast($value);

        if ($before === $after) {
            return;
        }

        DB::transaction(function () use ($key, $before, $after, $reason): void {
            DB::table('settings')->upsert(
                [['key' => $key, 'value' => json_encode($after), 'updated_at' => now()]],
                ['key'],
                ['value', 'updated_at'],
            );

            $this->audit->record('setting.changed', $key, ['value' => $before], ['value' => $after], $reason);
        });

        $this->cache->forget(self::CACHE_KEY);
    }

    /** @return array<string, string> */
    private function saved(): array
    {
        return $this->cache->remember(
            self::CACHE_KEY,
            60,
            fn (): array => DB::table('settings')->pluck('value', 'key')->all(),
        );
    }
}
