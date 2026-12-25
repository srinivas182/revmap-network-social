<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Billing\Contracts\Packages;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Support\HomeTime;
use Illuminate\Support\Str;

/** Open homes today, and homes that need something before people can see them. */
final class ListingsToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private readonly Packages $packages, private readonly Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($role)) {
            return [];
        }

        $live = Listing::query()->ownedBy($user, $role)->whereIn('status', Status::live())->count();
        $drafts = Listing::query()->ownedBy($user, $role)->where('status', Status::Draft->value)->count();

        return [new Kpi('On the market', number_format($live), $drafts === 0 ? 'Homes' : "{$drafts} ".Str::plural('draft', $drafts), 'plain', '/listings', order: 20)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($role)) {
            return [];
        }

        $tasks = [];
        $visits = Visit::query()->whereIn('listing_id', Listing::query()->ownedBy($user, $role)->whereIn('status', Status::live())->select('id'))->where('ends_at', '>', now())->where('starts_at', '<=', now('Australia/Melbourne')->endOfDay()->utc())->orderBy('starts_at')->limit(5)->get();
        $homes = Listing::query()->whereKey($visits->pluck('listing_id'))->get()->keyBy('id');

        foreach ($visits as $one) {
            $home = $homes->get($one->listing_id);
            $home === null || $tasks[] = new Task("Open home at {$one->starts_at->setTimezone(HomeTime::zone($home->state))->format('g:i a')}", $home->address(), $this->features->enabled('inspections.on', $user) ? 'Run' : 'See', $this->features->enabled('inspections.on', $user) ? "/inspections/open/{$one->id}" : "/listings/{$home->id}", 'info', 3);
        }

        $drafts = Listing::query()->ownedBy($user, $role)->where('status', Status::Draft->value)->with('media')->latest('id')->limit(100)->get();
        $ready = $drafts->filter(fn (Listing $one): bool => $one->missing() === [] && $one->package === null && $this->packages->needed($one->agency_id, $one->is_rental, $one->kind->value))->count();
        $ready > 0 && $tasks[] = new Task("{$ready} ".Str::plural('home', $ready).' ready to publish', 'Choose a package, and buyers can see '.($ready === 1 ? 'it' : 'them').'.', 'Publish', '/publish', 'warn', 4);

        $first = $drafts->first(fn (Listing $one): bool => $one->missing() !== []);
        $open = $drafts->filter(fn (Listing $one): bool => $one->missing() !== [])->count();
        $first === null || $tasks[] = new Task("{$open} ".Str::plural('home', $open).' to finish', ($first->address() ?: 'No address yet').'. Needs: '.Str::lcfirst($first->missing()[0]).'.', 'Finish', $open === 1 ? "/listings/{$first->id}" : '/listings', 'plain', 6);

        return $tasks;
    }

    private function mayUse(RoleContext $role): bool
    {
        return in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) && $role->can(Permission::Listings);
    }

    public function panels(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($role)) {
            return [];
        }

        $counts = Listing::query()->ownedBy($user, $role)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $items = array_map(fn (Status $one): array => ['label' => $one->label(), 'value' => (int) ($counts[$one->value] ?? 0)], Status::cases());

        return [new Panel('Your homes by step', 'bars', array_values(array_filter($items, fn (array $one): bool => $one['value'] > 0)), action: 'My listings', href: '/listings', order: 30)];
    }
}
