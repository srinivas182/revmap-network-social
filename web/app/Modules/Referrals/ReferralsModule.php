<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class ReferralsModule extends Module
{
    public function key(): string
    {
        return 'referrals';
    }

    public function name(): string
    {
        return 'Refer someone';
    }

    public function description(): string
    {
        return 'A member sends somebody who wants to buy, rent, sell or invest. A buyer or tenant goes to an agent. A seller or investor goes to SRE, who finds the agent.';
    }

    public function settings(): array
    {
        return [new SettingDefinition('referrals.hours', 'Hours to find an agent for a referred seller', 'Then it is late in the list of SRE.', 'integer', 24, ['min:1', 'max:240'])];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new MenuItem('Leads', '/admin/referrals', 'leads', 13, StaffArea::People)] : ($role->status === 'active' ? [new MenuItem('Refer someone', '/refer', 'refer', 24)] : []);
    }

    public function commands(): array
    {
        return [Forget::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('referrals:forget')->dailyAt('03:55')->onOneServer();
    }

    public function listeners(): array
    {
        return ['listing.changed' => [OnListingChanged::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function work(): string
    {
        return ReferralsWork::class;
    }

    public function samples(): string
    {
        return ReferralsSamples::class;
    }
}
