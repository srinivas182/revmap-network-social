<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Modules\Shield\Contracts\Watch;
use App\Platform\Features\Feature;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class ShieldModule extends Module
{
    public function key(): string
    {
        return 'shield';
    }

    public function name(): string
    {
        return 'Security watch';
    }

    public function description(): string
    {
        return 'Shows attacks and stopped tries, tells the team within minutes, and holds the plan for a data breach.';
    }

    public function features(): array
    {
        return [new Feature('shield.files', 'Virus check on every file', 'Each file that anyone sends is checked on our own server first. Start the virus service before you switch this on: without it, no file is accepted.')];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('shield.account-tries', 'Wrong tries for one account before an alert', 'Within 10 minutes, from 3 addresses or more.', 'integer', 10, ['min:5', 'max:200'], normal: [8, 50]),
            new SettingDefinition('shield.address-accounts', 'Accounts that one address tries before an alert', 'Within 10 minutes. A whole office shares one address, so not too low.', 'integer', 10, ['min:5', 'max:200'], normal: [8, 40]),
            new SettingDefinition('shield.close-minutes', 'Minutes that sign-in is closed for such an address', 'Devices that were used before still work. 0 never closes by itself.', 'integer', 60, ['min:0', 'max:1440'], normal: [30, 240]),
            new SettingDefinition('shield.all-tries', 'Wrong tries on the whole site before an alert', 'Within 10 minutes, and 5 times more than usual.', 'integer', 100, ['min:20', 'max:100000'], normal: [50, 2000]),
            new SettingDefinition('shield.keep-days', 'Days that the security log is kept', 'It holds network addresses, so not longer than needed.', 'integer', 90, ['min:30', 'max:365'], normal: [60, 180]),
            new SettingDefinition('shield.key-days', 'Days before a key should be changed', 'For the keys of outside services, such as Stripe and Brevo.', 'integer', 180, ['min:30', 'max:730'], normal: [90, 365]),
            new SettingDefinition('shield.cloudflare', 'Cloudflare stands in front of the site', 'Then we can see the country of a sign-in. Switch it on only when nobody can reach the server without Cloudflare.', 'boolean', false),
            ...array_map(fn (string $key, array $one): SettingDefinition => new SettingDefinition("shield.stop-{$key}", "Emergency stop: {$one[0]}", $one[1], 'boolean', false, isSensitive: true), array_keys(Brakes::ALL), Brakes::ALL),
            new SettingDefinition('shield.lead', 'Data breach: who leads', 'Name and phone. Decides, and keeps the time.', 'text', ''),
            new SettingDefinition('shield.tech', 'Data breach: who stops it', 'Name and phone. Closes the hole and keeps the evidence.', 'text', ''),
            new SettingDefinition('shield.legal', 'Data breach: who knows the law', 'Name and phone of the lawyer.', 'text', ''),
            new SettingDefinition('shield.words', 'Data breach: who talks to people', 'Name and phone. Writes to members, agencies and the press.', 'text', ''),
        ];
    }

    public function menu(): array
    {
        return [new MenuItem('Security watch', '/admin/security', 'shield', 48, StaffArea::Security)];
    }

    public function bindings(): array
    {
        return [Watch::class => Log::class];
    }

    public function commands(): array
    {
        return [Look::class, TidyLog::class, TryScanner::class, LookAtParts::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('shield:look')->everyMinute()->onOneServer()->withoutOverlapping(5);
        $schedule->command('shield:parts')->dailyAt('05:10')->timezone('Australia/Melbourne')->onOneServer();
        $schedule->command('shield:tidy')->dailyAt('04:40')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function overview(): string
    {
        return ShieldOverview::class;
    }

    public function work(): string
    {
        return ShieldWork::class;
    }

    public function launch(): string
    {
        return ShieldGates::class;
    }
}
