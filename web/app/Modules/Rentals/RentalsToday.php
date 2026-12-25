<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Models\User;
use App\Modules\Listings\Contracts\RentHomes;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** For whoever lets homes: applications nobody opened, and how many each home has. */
final readonly class RentalsToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private RentHomes $rents, private Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        $all = $this->open($user, $role);

        if ($all === null) {
            return [];
        }

        $new = $all->where('status', 'sent')->count();

        return [new Kpi('Applications', number_format($all->count()), $new === 0 ? 'All are opened' : "{$new} not opened yet", $new === 0 ? 'good' : 'warn', '/applications', order: 12)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        $new = $this->open($user, $role)?->where('status', 'sent')->count() ?? 0;

        return $new === 0 ? [] : [new Task("{$new} ".Str::plural('application', $new).' to read', 'People wait to hear where they stand.', 'Read', '/applications', 'warn', 2)];
    }

    public function panels(User $user, RoleContext $role): array
    {
        $all = $this->open($user, $role);

        if ($all === null) {
            return [];
        }

        $counts = $all->countBy('listing_id');
        $items = array_map(fn (int $id, array $home): array => ['label' => Str::before($home['address'], ','), 'value' => (int) ($counts[$id] ?? 0)], array_keys($mine = $this->rents->of($user, $role)), $mine);
        usort($items, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return [new Panel('Applications for each home', 'bars', array_slice($items, 0, 8), note: 'open now', action: 'Applications', href: '/applications', order: 12)];
    }

    /** @return Collection<int, Application>|null */
    private function open(User $user, RoleContext $role): ?Collection
    {
        if (! in_array($role->role, [Role::PropertyManager, Role::Staff, Role::Agency, Role::Agent], true) || ! $role->can(Permission::Listings) || ! $this->features->enabled('module.rentals', $user)) {
            return null;
        }

        $homes = array_keys($this->rents->of($user, $role));

        return $homes === [] ? null : Application::query()->whereIn('listing_id', $homes)->get()->filter(fn (Application $one): bool => $one->isOpen())->values();
    }
}
