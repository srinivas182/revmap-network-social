<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Leads\Contracts\CallLeads;
use App\Modules\Leads\Contracts\HomeBuyers;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Leads\Contracts\LostInterest;
use App\Modules\Leads\Contracts\ReferredLeads;
use App\Modules\Leads\Contracts\VisitLeads;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use App\Platform\Settings\Settings;
use Illuminate\Console\Scheduling\Schedule;

final class LeadsModule extends Module
{
    public function key(): string
    {
        return 'leads';
    }

    public function name(): string
    {
        return 'Leads';
    }

    public function description(): string
    {
        return 'Questions from homes, agents and adverts, and the leads that agents bring themselves. Two boards for each agency or business.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('leads.on', 'Enquiries and leads', 'Shows the forms on homes, agents and adverts, and the lead board.'),
            new Feature('leads.calls', 'Call list', 'Shows agents one person at a time: why they come first, what to ask, and the next one. Needs enquiries and leads.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('leads.members-only', 'Only members can send an enquiry', 'Off: everybody can ask, because many buyers do not want an account. On: people sign in or join first. The agent then always sees a member, and gets fewer enquiries.', 'boolean', false),
            new SettingDefinition('leads.by-agency', 'Agencies can make new leads', 'On: the owner and the office of an agency write down a lead, and refer people. Off: only the agent does. The agency still sees and gives out the leads of its agents.', 'boolean', false),
            new SettingDefinition('leads.late-hours', 'A lead is late after this many hours', 'It turns red, and we remind the agent or the business once.', 'integer', 2, ['min:1', 'max:168']),
            new SettingDefinition('leads.nudge-minutes', 'Remind the agent after this many minutes without an answer', 'One short alert, between 8 am and 8 pm. 0 means no reminder.', 'integer', 20, ['min:0', 'max:600'], normal: [10, 60]),
            new SettingDefinition('leads.keep-months', 'Keep personal details of leads for this many months', 'After that, only the numbers stay.', 'integer', 24, ['min:3', 'max:84']),
        ];
    }

    public function skills(): string
    {
        return LeadSkills::class;
    }

    public function menuFor(RoleContext $role): array
    {
        if ($role->role === Role::Admin) {
            return [new MenuItem('Enquiry types', '/admin/enquiry-types', 'help', 53, StaffArea::Pages)];
        }

        // The leads belong to the agents. An agency sees them in its business report, and gets the page back when HQ lets it write leads.
        return in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser], true) && app(Features::class)->enabled('leads.on', auth()->user()) ? [new MenuItem('Enquiries', '/enquiries', 'enquiries', 12, permission: Permission::Leads), ...($role->role === Role::Agency && ! app(Settings::class)->get('leads.by-agency') ? [] : [new MenuItem($role->role === Role::Agent ? 'All my leads' : 'Leads', '/leads', 'leads', 12, permission: Permission::Leads)])] : [];
    }

    public function bindings(): array
    {
        return [LostInterest::class => Gone::class, LeadFacts::class => Facts::class, VisitLeads::class => Visits::class, CallLeads::class => Calls::class, HomeBuyers::class => Buyers::class, ReferredLeads::class => Referred::class];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class], 'people.role-changed' => [OnRoleChanged::class], 'inbox.answered' => [OnAnswered::class], 'listing.changed' => [OnListingChanged::class]];
    }

    public function opens(): array
    {
        return ['leads' => LeadDoor::class, 'enquiries' => LeadDoor::class];
    }

    public function commands(): array
    {
        return [Rounds::class, Forget::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('leads:rounds')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
        $schedule->command('leads:forget')->dailyAt('03:10')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function overview(): string
    {
        return LeadsOverview::class;
    }

    public function today(): string
    {
        return LeadsToday::class;
    }

    public function figures(): string
    {
        return LeadsFigures::class;
    }

    public function help(): string
    {
        return LeadsHelp::class;
    }

    public function region(): string
    {
        return LeadsRegion::class;
    }

    public function samples(): string
    {
        return LeadsSamples::class;
    }

    public function known(): string
    {
        return KnownLeads::class;
    }

    public function moments(): string
    {
        return JobMoments::class;
    }
}
