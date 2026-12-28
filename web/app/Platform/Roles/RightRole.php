<?php

declare(strict_types=1);

namespace App\Platform\Roles;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Finds the role that a page is for, among the roles that one person has. */
final readonly class RightRole
{
    /** On a route: any role may come, and the page itself says who it is for. */
    public const ANY = 'any';

    public function __construct(private CurrentRole $current, private ModuleRegistry $modules, private Container $container, private Router $router, private Features $features) {}

    public function isOn(User $user): bool
    {
        return $this->features->enabled('people.right-role', $user);
    }

    /**
     * The best one first. The role in use wins when it fits as well as another.
     *
     * @param  list<string>  $roles
     * @return list<RoleContext>
     */
    public function fits(User $user, string $path, array $roles): array
    {
        $now = $this->current->get();
        $rank = [];

        foreach ($this->current->all($user) as $at => $one) {
            if ($one->role === Role::Admin || $one->isStopped() || ! in_array(self::ANY, $roles, true) && ! in_array($one->role->value, $roles, true)) {
                continue;
            }

            $says = $this->current->as($one, fn (): ?bool => $this->says($user, $path));

            if ($says !== false) {
                $rank[] = [[$says === true ? 0 : 1, $one->id === $now?->id ? 0 : 1, $one->approved ? 0 : ($one->status === 'waiting' ? 1 : 2), $at], $one];
            }
        }

        usort($rank, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($rank, 1);
    }

    /** The app asks before it opens a link. Gives the new role, or null when nothing has to change. */
    public function openFor(User $user, string $path): ?RoleContext
    {
        $path = '/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        $roles = $this->rolesOf($path);

        if ($roles === [] || ! $this->isOn($user)) {
            return null;
        }

        $best = $this->fits($user, $path, $roles)[0] ?? null;

        return $best === null || $best->id === $this->current->get()?->id ? null : $this->current->switchTo($user, $best->id);
    }

    /** @return list<string> the roles on the route of this page */
    private function rolesOf(string $path): array
    {
        try {
            $route = $this->router->getRoutes()->match(Request::create($path));
        } catch (HttpException) {
            return [];
        }

        $lists = [];

        foreach ($route->gatherMiddleware() as $one) {
            if (is_string($one) && str_starts_with($one, 'role:')) {
                $lists[] = explode(',', substr($one, 5));
            }
        }

        return $lists === [] ? [] : array_values(array_intersect(...$lists, ...[$lists[0]]));
    }

    /** False when a page is known to belong to another role than the one in use. */
    public function mayOpen(User $user, string $path): bool
    {
        return $this->says($user, $path) !== false;
    }

    private function says(User $user, string $path): ?bool
    {
        if (preg_match('#^/([a-z-]+)/(\d{1,18})(?:/|$)#', $path, $found) !== 1) {
            return null;
        }

        foreach ($this->modules->all() as $module) {
            $class = $module->opens()[$found[1]] ?? null;

            if ($class !== null) {
                try {
                    return $this->container->make($class)->mayOpen($user, (int) $found[2]);
                } catch (HttpException) {
                    return false;
                }
            }
        }

        return null;
    }
}
