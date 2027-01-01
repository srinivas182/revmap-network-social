<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Feeds\Contracts\SoldlyDoor;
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

final class FeedsModule extends Module
{
    public function key(): string
    {
        return 'feeds';
    }

    public function name(): string
    {
        return 'CRM feeds';
    }

    public function description(): string
    {
        return 'Takes listings from Soldly, Eagle and any CRM that sends ReaXML, and keeps them fresh.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('CRM feeds', '/admin/feeds', 'feeds', 18, StaffArea::Feeds)];
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            $role->role === Role::Admin => $this->menu(),
            in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) && $role->can(Permission::Crm) && app(Features::class)->enabled('feeds.self-service', auth()->user()) => [new MenuItem('Integrations', '/crm', 'feeds', 17, permission: Permission::Crm)],
            default => [],
        };
    }

    public function features(): array
    {
        return [
            new Feature('feeds.self-service', 'Agencies connect their CRM', 'The page where an agency connects its CRM and answers questions.'),
            new Feature('feeds.agents', 'Agents connect their own CRM', 'An agent can add a CRM of their own beside the one of their agency.'),
            new Feature('feeds.soldly-connect', 'Connect Soldly with one button', 'The agency signs in to Soldly and says yes. Needs the Soldly keys under Integrations.'),
            ...array_map(fn (Crm $crm): Feature => new Feature($crm->switch(), "{$crm->label()} is open", $crm->givesAddress() ? ($crm === Crm::Soldly ? 'We collect from Soldly every 15 minutes. Nothing has to be arranged first.' : 'Any CRM that sends ReaXML, by an address or a private link.') : 'Turn on when this company has added Social Real Estate.'), Crm::cases()),
        ];
    }

    public function bindings(): array
    {
        return [RemoteFolder::class => FtpFolder::class, SoldlyDoor::class => NewsFromSoldly::class];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('feeds.hold-homes', 'Homes that may leave the site in one day without a question', 'Through the CRM. More than this wait until the agency says yes.', 'integer', 5, ['min:2', 'max:500'], normal: [3, 20]),
            new SettingDefinition('feeds.hold-part', 'And at least this percent of the homes of the agency', 'So a big agency is not asked for a normal day.', 'integer', 25, ['min:5', 'max:100'], normal: [10, 50]),
            new SettingDefinition('feeds.alert-email', 'Send feed warnings to', 'We email this address when an agency\'s feed stops, and when it works again.', 'email', null),
            new SettingDefinition('feeds.server-port', 'Port of our FTP server', 'Nearly always 21.', 'integer', 21, ['min:1', 'max:65535']),
            new SettingDefinition('feeds.server-sftp-port', 'Port for SFTP', 'Another than 22 when people also sign in to that server itself.', 'integer', 22, ['min:1', 'max:65535']),
            new SettingDefinition('feeds.server', 'Name of our FTP server', 'Such as ftp.socialrealestate.ai. Agencies whose CRM sends files get an account on it. Leave empty until the server is ready.', 'string', null, ['regex:/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i']),
        ];
    }

    public function listeners(): array
    {
        return ['listing.changed' => [OnHomeChanged::class], 'lead.came' => [OnLead::class], 'people.role-changed' => [OnRoleChanged::class]];
    }

    public function commands(): array
    {
        return [CollectFiles::class, CollectAll::class, LookAtSoldly::class, CleanUp::class, Watch::class, Nightly::class, ServerIsReady::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('feeds:collect')->everyMinute()->withoutOverlapping(10)->onOneServer();
        $schedule->command('feeds:collect-addresses')->everyFifteenMinutes()->withoutOverlapping(10)->onOneServer();
        $schedule->command('feeds:soldly')->everyMinute()->withoutOverlapping(10)->onOneServer();
        $schedule->command('feeds:watch')->everyFifteenMinutes()->withoutOverlapping(10)->onOneServer();
        $schedule->command('feeds:nightly')->dailyAt('02:20')->timezone('Australia/Melbourne')->onOneServer();
        $schedule->command('feeds:clean-up')->daily()->onOneServer();
    }

    public function overview(): string
    {
        return FeedsOverview::class;
    }

    public function figures(): string
    {
        return FeedsFigures::class;
    }

    public function speed(): string
    {
        return FeedsSpeed::class;
    }

    public function region(): string
    {
        return FeedsRegion::class;
    }

    public function launch(): string
    {
        return FeedsGates::class;
    }
}
