<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\Arrivals;
use App\Modules\People\Contracts\BusinessRegister;
use App\Modules\People\Contracts\Faces;
use App\Modules\People\Contracts\HomeAddress;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\People\Contracts\Signatures;
use App\Platform\Features\Feature;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\RoleSource;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Auth\Events\Login;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Inertia\Inertia;

final class PeopleModule extends Module
{
    public function key(): string
    {
        return 'people';
    }

    public function name(): string
    {
        return 'People and roles';
    }

    public function description(): string
    {
        return 'Roles, agencies, teams, permissions, and ABN and licence checks.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [
            new MenuItem('Approvals', '/admin/approvals', 'checks', 13, StaffArea::Approvals),
            new MenuItem('People', '/admin/people', 'people', 14, StaffArea::People),
            new MenuItem('Agencies', '/admin/agencies', 'team', 14, StaffArea::People),
            new MenuItem('Role rules', '/admin/modules?only=people', 'switches', 14, StaffArea::Switches),
            new MenuItem('SRE team', '/admin/team', 'team', 65, StaffArea::Team),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        if ($role->role === Role::Admin) {
            return $this->menu();
        }

        $items = [new MenuItem('Dashboard', '/dashboard', 'home', 10)];

        if ($role->agencyId !== null && $role->approved) {
            $items[] = new MenuItem('Team', '/team', 'team', 20, permission: Permission::Team);
        }

        $items[] = new MenuItem('My profile', '/profile', 'profile', 25);

        if ($role->role->needsAbn()) {
            $items[] = new MenuItem('My checks', "/checks/{$role->id}", 'checks', 800);
        }

        return $items;
    }

    public function commands(): array
    {
        return [FollowLicences::class, Leavers::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('people:follow-licences')->timezone('Australia/Melbourne')->dailyAt('08:00')->onOneServer();
        $schedule->command('people:leavers')->hourly()->onOneServer();
    }

    public function bindings(): array
    {
        return [Faces::class => Portraits::class, Arrivals::class => People::class, Memberships::class => People::class, RoleSource::class => People::class, AgencyDirectory::class => Directory::class, PublicPeople::class => Showcase::class, Signatures::class => SignatureMaker::class, BusinessRegister::class => AbnRegister::class, HomeAddress::class => Address::class];
    }

    public function boot(): void
    {
        Event::listen(Login::class, FirstRole::class);
        Inertia::share('myPhoto', function (): ?string {
            $id = auth()->id();

            return $id === null ? null : app(Showcase::class)->address(AgentProfile::query()->find($id)?->photo, 's');
        });
    }

    public function overview(): string
    {
        return PeopleOverview::class;
    }

    public function features(): array
    {
        return [
            new Feature('people.right-role', 'Links open in the right role', 'Someone with several roles opens an alert or an email, and the page opens in the role that it is for.'),
            new Feature('people.more-roles', 'Offer another role on the dashboard', 'Two roles that people like this often add, with one button.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('people.check-hours', 'Check new members within this many hours', 'Agents, agencies, groups and new licences.', 'integer', 24, ['min:1', 'max:120']),
            new SettingDefinition('people.through-agency', 'Agents join through an agency', 'On: an agent chooses an agency, and the yes of the agency opens the role. SRE does not have to approve it, and can still pause it. Off: an agent can join with an agency or alone, and SRE approves whoever is alone.', 'boolean', true),
            new SettingDefinition('people.closed-until-yes', 'Dashboard opens after approval', 'On: a new agent or agency sees how far the approval is, and the dashboard opens after the yes. Off: they can look around before.', 'boolean', true),
            new SettingDefinition('people.one-agent-type', 'One kind of agent for each person', 'On: a person is a listing agent, a buyers agent or a property manager. Off: one person can have all three.', 'boolean', true),
            new SettingDefinition('people.one-agency', 'An agent works for one agency', 'On: an agent leaves the first agency before joining another one. Off: an agent can work for two.', 'boolean', true),
            new SettingDefinition('people.community-alone', 'A community group has its own login', 'On: the group role cannot stand beside another role. Off: one login can have both. Who has both today keeps them.', 'boolean', true),
            new SettingDefinition('people.highest-first', 'Open the highest role after sign-in', 'Off: someone starts in the role they used last. On: they start in the first role of the list below that they have.', 'boolean', false),
            new SettingDefinition('people.group-titles', 'Titles in a community group', 'With commas between them. A person chooses one when their group asks to be checked. Taking one away changes nothing for who has it.', 'text', 'President, Chairperson, Secretary, Treasurer, Committee member, Principal, Manager, Coordinator, Volunteer', ['max:600', 'regex:/^[^\d<>]+$/']),
            new SettingDefinition('people.role-order', 'The order of the roles, the highest first', 'It counts while “Open the highest role after sign-in” is on, and only for roles that are approved. Move a role up or down.', 'text', FirstRole::ORDER, ['regex:/^(?:'.str_replace(',', '|', FirstRole::ORDER).')(?: ?, ?(?:'.str_replace(',', '|', FirstRole::ORDER).'))*$/']),
        ];
    }

    public function finds(): string
    {
        return PeopleFinds::class;
    }

    public function work(): string
    {
        return ChecksWork::class;
    }

    public function sensitive(): array
    {
        return ['people.staff' => StaffDesk::class];
    }

    public function figures(): string
    {
        return PeopleFigures::class;
    }

    public function region(): string
    {
        return PeopleRegion::class;
    }

    public function samples(): string
    {
        return PeopleSamples::class;
    }
}
