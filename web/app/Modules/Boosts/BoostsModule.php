<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Boosts\Contracts\BoostPrice;
use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Listings\Contracts\EarlyDoor;
use App\Modules\Search\Contracts\TopPlaces;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class BoostsModule extends Module
{
    public function key(): string
    {
        return 'boosts';
    }

    public function name(): string
    {
        return 'Seen first';
    }

    public function description(): string
    {
        return 'Early Access for members, boosts and featured homes, and an honest page with what they did.';
    }

    /** The clock that opens homes always runs, so no home stays hidden. */
    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('boosts.on', 'Boost and Featured', 'Paid places in search, always marked. Needs prices under Packages.'),
            new Feature('early.on', 'Early Access for members', 'Agents and buyers agents see homes first, then paid members and whom they invite, then everyone. Needs a price under Packages.'),
            new Feature('early.mark', 'Member number on Early Access photos', 'The number of the member and the time stand across each photo and floor plan of a home in Early Access, and never on a public home.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('boosts.by-snb', 'An agent boosts a home by raising its SNB', 'On: a big raise makes the home Featured, and only Featured homes stand on top, the highest percent of its package first. A smaller raise makes it Boosted: people find it with that order in the search. Both stay until the home is sold or withdrawn. Off: boosts and featured places by the day, at the prices under Packages.', 'boolean', true),
            new SettingDefinition('boosts.least', 'Smallest raise of an SNB, in dollars', 'The agent types any amount from here.', 'integer', 25, ['min:1', 'max:10000'], normal: [10, 100]),
            new SettingDefinition('boosts.featured-from', 'Featured when the agent pays more than this on top, in % of the package', 'All raises of the home together, counted from the full price of its package.', 'integer', 30, ['min:1', 'max:1000'], normal: [20, 100]),
            new SettingDefinition('boosts.days', 'Days that a raise keeps its place', '0 means until the home is sold or withdrawn. The SNB itself stays.', 'integer', 0, ['min:0', 'max:365']),
            new SettingDefinition('boosts.top', 'Boosted homes on top of the first page', 'Only for boosts by the day. More homes on top hides more new homes from buyers.', 'integer', 3, ['min:1', 'max:8'], normal: [2, 4]),
            new SettingDefinition('boosts.featured-most', 'Featured homes in one postcode at the same time', 'They share the place equally, so 6 homes get a sixth each.', 'integer', 6, ['min:1', 'max:30'], normal: [3, 8]),
            new SettingDefinition('boosts.helped', 'How many more people count as help, in %', 'Below this we say plainly that it did not help.', 'integer', 10, ['min:1', 'max:100'], normal: [5, 25]),
            new SettingDefinition('boosts.again', 'Same days again for free when it did not bring more people', 'Once for each purchase.', 'boolean', true),
            new SettingDefinition('early.campaign-days', 'Days of an Early Access campaign', 'All steps together. After them the home stays on the site until it is sold or taken off.', 'integer', 25, ['min:3', 'max:60'], normal: [14, 30]),
            new SettingDefinition('early.least-homes', 'Sell Early Access only when this many homes are in it', 'With fewer homes nobody can buy it, so nobody pays for an empty page. 0 always sells.', 'integer', 1, ['min:0', 'max:1000'], normal: [0, 50]),
            new SettingDefinition('early.agent-days', 'Step 1: days for agents and buyers agents only', 'They see it as part of their subscription. The listing agent can change it for each home.', 'integer', 5, ['min:1', 'max:30'], normal: [2, 10]),
            new SettingDefinition('early.days', 'Step 2: days for paid members too', 'Then the home is open to everyone. The listing agent can change it for each home.', 'integer', 7, ['min:1', 'max:30'], normal: [3, 14]),
            new SettingDefinition('early.soon-days', 'Days in Coming soon after that', 'Then the home is live. 0 skips it, and then agents are not asked for it.', 'integer', 0, ['min:0', 'max:14']),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        $on = fn (string $switch): bool => app(Features::class)->enabled($switch, auth()->user());

        return match (true) {
            $role->role === Role::Admin => [new MenuItem('Seen first', '/admin/boosts', 'boosts', 17, StaffArea::Listings)],
            in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::Seller], true) => $on('boosts.on') && app(Shop::class)->isOpen() ? [new MenuItem('Boost property ranking', '/boosts', 'boosts', 17, permission: Permission::Listings)] : [],
            default => $on('early.on') ? [new MenuItem('Early Access', '/early', 'early', 12)] : [],
        };
    }

    public function bindings(): array
    {
        return [BoostPrice::class => Raises::class, EarlyDoor::class => Door::class, TopPlaces::class => Stage::class, EarlyHomes::class => Window::class];
    }

    public function listeners(): array
    {
        return ['billing.paid' => [OnPaid::class], 'billing.changed' => [OnMoneyBack::class], 'listing.changed' => [OnListingChanged::class]];
    }

    public function work(): string
    {
        return BoostsWork::class;
    }

    public function commands(): array
    {
        return [BoostsClock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('boosts:clock')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
    }

    public function boot(): void
    {
        Inertia::share('boosting', fn (): bool => app(Features::class)->enabled('boosts.on', auth()->user()) && app(Shop::class)->isOpen());
    }
}
