<?php

declare(strict_types=1);

namespace App\Platform\Helper;

use App\Models\User;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\RoleContext;
use Illuminate\Contracts\Container\Container;

/** What every module can do for one person. */
final readonly class Help
{
    public function __construct(private ModuleRegistry $modules, private Container $container) {}

    /** @return list<Sign> the most urgent first */
    public function signs(User $user, RoleContext $role): array
    {
        $signs = array_merge(...array_map(fn (ProvidesHelp $one): array => $one->signs($user, $role), $this->sources()), ...[[]]);
        usort($signs, fn (Sign $a, Sign $b): int => $a->priority <=> $b->priority);

        return $signs;
    }

    /** @return list<Topic> */
    public function topics(User $user, RoleContext $role): array
    {
        return array_merge(...array_map(fn (ProvidesHelp $one): array => $one->topics($user, $role), $this->sources()), ...[[]]);
    }

    /** @return list<ProvidesHelp> */
    private function sources(): array
    {
        $sources = [];

        foreach ($this->modules->all() as $module) {
            $module->help() !== null && $sources[] = $this->container->make($module->help());
        }

        return $sources;
    }
}
