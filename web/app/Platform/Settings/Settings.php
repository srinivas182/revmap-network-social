<?php

declare(strict_types=1);

namespace App\Platform\Settings;

use App\Platform\Audit\Audit;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Cache\CacheManager;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Settings
{
    public const TRIAL = 'settings.trial';

    private const CACHE_KEY = 'platform.settings';

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly CacheManager $cache,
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
        $trial = $this->trial();

        if (array_key_exists($key, $trial)) {
            return $definition->cast($trial[$key]);
        }

        return $this->real($key);
    }

    /** What everyone has, also while someone tries another value. */
    public function real(string $key): string|int|bool|null
    {
        $definition = $this->definition($key);
        $saved = $this->saved();

        return array_key_exists($key, $saved)
            ? $definition->cast(json_decode($saved[$key], true))
            : $definition->default;
    }

    public function set(string $key, mixed $value, string $reason): void
    {
        $before = $this->real($key);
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

        $this->cache->memo()->forget(self::CACHE_KEY);
        // Inside a longer job, a page that opens now would remember the old value again. So once more when it is saved.
        DB::afterCommit(fn () => $this->cache->memo()->forget(self::CACHE_KEY));
    }

    /**
     * Values that one person at SRE is trying out. Only they see them, and only when they look at a page:
     * nothing that is saved, sent or charged ever uses one.
     *
     * @return array<string, mixed>
     */
    public function trial(): array
    {
        $request = request();

        return $request->isMethod('GET') && $request->hasSession() && $request->user()?->is_staff === true ? (array) $request->session()->get(self::TRIAL, []) : [];
    }

    /** @return array<string, string> */
    private function saved(): array
    {
        return $this->cache->memo()->remember(
            self::CACHE_KEY,
            60,
            fn (): array => DB::table('settings')->pluck('value', 'key')->all(),
        );
    }
}
