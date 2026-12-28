<?php

declare(strict_types=1);

namespace App\Platform\Features;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\RoleSource;
use Illuminate\Cache\CacheManager;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Features
{
    private const CACHE_KEY = 'platform.feature-switches';

    private const LISTS_KEY = 'features.lists';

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
        $audience = $this->audience($key);

        return $audience->includes($subject) || ($audience === Audience::Chosen && $subject instanceof User && $this->isChosen($key, $subject));
    }

    /** @return array{roles: list<string>, agencies: list<int>, people: list<int>} who may use a switch that is for a few */
    public function chosen(string $key): array
    {
        $list = $this->lists()[$key] ?? [];

        return ['roles' => $list['roles'] ?? [], 'agencies' => $list['agencies'] ?? [], 'people' => $list['people'] ?? []];
    }

    private function isChosen(string $key, User $user): bool
    {
        $list = $this->chosen($key);

        if (in_array($user->id, $list['people'], true)) {
            return true;
        }

        foreach ($list['roles'] === [] && $list['agencies'] === [] ? [] : app(RoleSource::class)->all($user) as $role) {
            if (in_array($role->role->value, $list['roles'], true) || ($role->agencyId !== null && in_array($role->agencyId, $list['agencies'], true))) {
                return true;
            }
        }

        return false;
    }

    /** Someone changed this switch at least once. */
    public function isTouched(string $key): bool
    {
        return isset($this->saved()[$key]);
    }

    /** @param array{roles: list<string>, agencies: list<int>, people: list<int>}|null $chosen */
    public function change(string $key, Audience $audience, string $reason, ?array $chosen = null): void
    {
        $before = $this->audience($key);
        $chosen = $audience === Audience::Chosen ? ($chosen ?? $this->chosen($key)) : null;
        $list = $before === Audience::Chosen ? $this->chosen($key) : null;

        if ($before === $audience && $chosen === $list) {
            return;
        }

        DB::transaction(function () use ($key, $audience, $before, $reason, $chosen, $list): void {
            FeatureSwitch::query()->updateOrCreate(['key' => $key], ['audience' => $audience, 'chosen' => $chosen]);

            $this->audit->record(
                action: 'switch.changed',
                subject: $key,
                before: ['audience' => $before->value, ...($list === null ? [] : ['chosen' => $list])],
                after: ['audience' => $audience->value, ...($chosen === null ? [] : ['chosen' => $chosen])],
                reason: $reason,
            );
        });

        $this->cache->memo()->forget(self::CACHE_KEY);
        $this->cache->memo()->forget(self::LISTS_KEY);
        // Inside a longer job, a page that opens now would remember the old value again. So once more when it is saved.
        DB::afterCommit(function (): void {
            $this->cache->memo()->forget(self::CACHE_KEY);
            $this->cache->memo()->forget(self::LISTS_KEY);
        });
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

    /** @return array<string, array{roles?: list<string>, agencies?: list<int>, people?: list<int>}> */
    private function lists(): array
    {
        return $this->cache->memo()->remember(self::LISTS_KEY, 60, fn (): array => FeatureSwitch::query()->whereNotNull('chosen')->get()->mapWithKeys(fn (FeatureSwitch $one): array => [$one->key => $one->chosen ?? []])->all());
    }
}
