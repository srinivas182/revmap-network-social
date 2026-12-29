<?php

declare(strict_types=1);

namespace App\Platform\Overview;

use App\Models\User;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;

/** How many things wait behind each line of the menu. The same jobs as on the first page, so the two never differ. */
final readonly class Waiting
{
    private const SECONDS = 60;

    public function __construct(private Today $today, private ModuleRegistry $modules, private Container $container, private Features $features) {}

    /**
     * @param  list<string>  $pages  the addresses in the menu
     * @return array<string, int>
     */
    public function of(User $user, RoleContext $role, array $pages): array
    {
        return Cache::remember(self::key($user, $role), self::SECONDS, function () use ($user, $role, $pages): array {
            $found = [];

            foreach ($role->role === Role::Admin ? $this->forAdmin() : $this->today->of($user, $role)['tasks'] as $task) {
                $page = $this->pageOf((string) parse_url($task->href, PHP_URL_PATH), $pages);

                if ($page !== null) {
                    // "5 people wait for an answer" is five; "Call Mia back" is one.
                    $found[$page] = ($found[$page] ?? 0) + ($task->count ?? (preg_match('/^(\d{1,4})\b/', $task->title, $number) === 1 ? (int) $number[1] : 1));
                }
            }

            return $found;
        });
    }

    /** Someone did something, so the next page counts again. */
    public static function forget(User $user, RoleContext $role): void
    {
        Cache::forget(self::key($user, $role));
    }

    private static function key(User $user, RoleContext $role): string
    {
        return "waiting:{$user->id}:{$role->id}";
    }

    /** @return list<Task> */
    private function forAdmin(): array
    {
        $tasks = [];

        foreach ($this->modules->all() as $module) {
            $source = $module->overview() === null || ! $module->isCore() && $this->features->audience($module->switchKey()) === Audience::Off ? null : $this->container->make($module->overview());
            $source instanceof ProvidesOverview && array_push($tasks, ...$source->tasks());
        }

        return $tasks;
    }

    /** @param list<string> $pages */
    private function pageOf(string $path, array $pages): ?string
    {
        $best = null;

        foreach ($pages as $page) {
            // The first page itself is where the jobs are listed, so it needs no number.
            if (! in_array($page, ['/admin', '/dashboard'], true) && ($path === $page || str_starts_with($path, "{$page}/")) && strlen($page) > strlen((string) $best)) {
                $best = $page;
            }
        }

        return $best;
    }
}
