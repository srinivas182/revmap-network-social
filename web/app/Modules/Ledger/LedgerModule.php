<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use Illuminate\Console\Scheduling\Schedule;

final class LedgerModule extends Module
{
    public function key(): string
    {
        return 'ledger';
    }

    public function name(): string
    {
        return 'Ledger and wallet';
    }

    public function description(): string
    {
        return 'The permanent record of money for members, their wallet and statements, and the report for the accountant.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [new Feature('wallet.on', 'Wallet', 'Members see what is available, what comes, and their statements. The ledger itself always works.')];
    }

    public function skills(): string
    {
        return WalletSkills::class;
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new MenuItem('Ledger', '/admin/ledger', 'ledger', 19, StaffArea::Money)] : (app(Features::class)->enabled('wallet.on', auth()->user()) ? [new MenuItem('My wallet', '/wallet', 'money', 14)] : []);
    }

    public function commands(): array
    {
        return [ProveLedger::class, TellStatements::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('ledger:prove')->dailyAt('03:20')->withoutOverlapping(120)->onOneServer();
        $schedule->command('ledger:statements')->monthlyOn(1, '09:10')->timezone(Period::ZONE)->onOneServer();
    }

    public function bindings(): array
    {
        return [Ledger::class => Books::class];
    }

    public function overview(): string
    {
        return LedgerOverview::class;
    }

    public function sensitive(): array
    {
        return ['ledger.correct' => Correct::class];
    }

    public function figures(): string
    {
        return LedgerFigures::class;
    }
}
