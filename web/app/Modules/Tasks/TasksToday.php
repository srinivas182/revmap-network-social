<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Roles\RoleContext;

final readonly class TasksToday implements ProvidesToday
{
    public function __construct(private Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if (! $this->features->enabled('module.tasks', $user)) {
            return [];
        }

        $open = Job::query()->where('for_user_id', $user->id)->whereNull('done_at')->toBase()->selectRaw('count(*) as total, count(*) filter (where due_on < ?) as late', [Job::today()->toDateString()])->first();

        // Someone who never used it does not need an empty number.
        return $open === null || (int) $open->total === 0 ? [] : [new Kpi('My tasks to do', number_format((int) $open->total), (int) $open->late === 0 ? 'None is late' : "{$open->late} late", (int) $open->late === 0 ? 'good' : 'bad', '/tasks', order: 14)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        return $this->features->enabled('module.tasks', $user) ? Due::of($user) : [];
    }
}
