<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Support\Str;

final class InspectionsToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private readonly Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $coming = Booking::query()->ranBy($user, $role)->coming()->where('starts_at', '<', now()->addDays(7))->sum('people');

        return [new Kpi('Visitors booked', number_format((int) $coming), 'Next 7 days', 'plain', '/inspections', order: 15)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if ($role->role === Role::Buyer && $this->features->enabled('inspections.on', $user)) {
            $next = Booking::query()->where('person_id', $user->id)->coming()->orderBy('starts_at')->first();

            return $next === null ? [] : [new Task($next->status === 'asked' ? 'Your visit waits for a yes' : 'Your next visit', $next->starts_at->isToday() ? 'Today' : $next->starts_at->format('l j F'), 'See', '/my-visits', 'info', 2)];
        }

        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $asks = Booking::query()->ranBy($user, $role)->coming()->where('status', 'asked')->count();
        $thank = FollowUpController::waiting($user, $role)->count();

        return [
            ...($asks === 0 ? [] : [new Task("{$asks} ".Str::plural('person', $asks).' '.($asks === 1 ? 'asks' : 'ask').' for a visit', 'Say yes, or name another time.', 'Answer', '/inspections', 'warn', 2)]),
            ...($thank === 0 ? [] : [new Task("Thank {$thank} ".Str::plural('visitor', $thank), 'The words are ready to send.', 'Send', '/inspections/follow-up', 'warn', 3)]),
        ];
    }

    private function mayUse(User $user, RoleContext $role): bool
    {
        return in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) && $role->can(Permission::Inspections) && $this->features->enabled('inspections.on', $user);
    }

    public function panels(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $weeks = Booking::query()->ranBy($user, $role)->toBase()->whereNotNull('came_at')->where('came_at', '>=', now()->subWeeks(7)->startOfWeek())->selectRaw("date_trunc('week', came_at)::date as week, sum(people) as total")->groupBy('week')->pluck('total', 'week');

        return [new Panel('People who came to your homes', 'columns', Panel::weeks($weeks), note: 'by week', action: 'Inspections', href: '/inspections', order: 20)];
    }
}
