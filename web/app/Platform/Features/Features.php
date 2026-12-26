<?php

declare(strict_types=1);

namespace App\Platform\Features;

use App\Platform\Audit\Audit;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Cache\CacheManager;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Features
{
    private const CACHE_KEY = 'platform.feature-switches';

    /** @var array<string, Feature>|null one page asks about twenty times */
    private ?array $definitions = null;

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly CacheManager $cache,
        private readonly Audit $audit,
    ) {}

    /** @return array<string, Feature> every switch the code knows about */
    public function definitions(): array
    {
        return $this->definitions ??= $this->read();
    }

    /** @return array<string, Feature> */
    private function read(): array
    {
        $features = [];

        foreach ($this->modules->all() as $module) {
            if (! $module->isCore()) {
                $features[$module->switchKey()] = new Feature(
                    $module->switchKey(), $module->name(), $module->description(), $module->defaultAudience(),
                );
            }

            foreach ($module->features() as $feature) {
                $features[$feature->key] = $feature;
            }
        }

        return $features;
    }

    public function audience(string $key): Audience
    {
        $definition = $this->definitions()[$key]
            ?? throw new InvalidArgumentException("There is no switch called [{$key}].");

        $saved = $this->saved()[$key] ?? null;

        return $saved === null ? $definition->default : Audience::from($saved);
    }

    public function enabled(string $key, ?FeatureSubject $subject = null): bool
    {
        return $this->audience($key)->includes($subject);
    }

    /** Someone changed this switch at least once. */
    public function isTouched(string $key): bool
    {
        return isset($this->saved()[$key]);
    }

    public function change(string $key, Audience $audience, string $reason): void
    {
        $before = $this->audience($key);

        if ($before === $audience) {
            return;
        }

        DB::transaction(function () use ($key, $audience, $before, $reason): void {
            FeatureSwitch::query()->updateOrCreate(['key' => $key], ['audience' => $audience]);

            $this->audit->record(
                action: 'switch.changed',
                subject: $key,
                before: ['audience' => $before->value],
                after: ['audience' => $audience->value],
                reason: $reason,
            );
        });

        $this->cache->memo()->forget(self::CACHE_KEY);
        // Inside a longer job, a page that opens now would remember the old value again. So once more when it is saved.
        DB::afterCommit(fn () => $this->cache->memo()->forget(self::CACHE_KEY));
    }

    /** @return array<string, string> */
    private function saved(): array
    {
        return $this->cache->memo()->remember(
            self::CACHE_KEY,
            60,
            fn (): array => FeatureSwitch::query()->toBase()->pluck('audience', 'key')->all(),
        );
    }
}
