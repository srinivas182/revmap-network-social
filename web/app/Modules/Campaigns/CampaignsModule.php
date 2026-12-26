<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class CampaignsModule extends Module
{
    public function key(): string
    {
        return 'campaigns';
    }

    public function name(): string
    {
        return 'Campaigns';
    }

    public function description(): string
    {
        return 'Ready emails that go by themselves on the right day: birthdays, thank you, a new price, sold near you. With the logo, name and signature of the agency.';
    }

    public function settings(): array
    {
        return [new SettingDefinition('campaigns.advice', 'Who approved the campaign emails', 'The lawyer and the date. Without it nobody can switch a campaign on.', 'text', null, ['max:160'], isSensitive: true)];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->status === 'active' && Catalogue::for($role->role) !== [] ? [new MenuItem('Campaigns', '/campaigns', 'campaigns', 13, $role->role === Role::Admin ? StaffArea::Pages : null)] : [];
    }

    public function commands(): array
    {
        return [SendCampaigns::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('campaigns:send')->hourlyAt(5)->withoutOverlapping(50)->onOneServer();
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function samples(): string
    {
        return CampaignsSamples::class;
    }

    public function moments(): string
    {
        return FriendMoments::class;
    }
}
