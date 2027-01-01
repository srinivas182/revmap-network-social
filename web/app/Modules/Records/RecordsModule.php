<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class RecordsModule extends Module
{
    public function key(): string
    {
        return 'records';
    }

    public function name(): string
    {
        return 'Property Card';
    }

    public function description(): string
    {
        return 'Owners keep their home in photos, room by room, with sizes, surfaces and appliances. Private, for an insurer one day, and for a listing when they sell.';
    }

    public function menuFor(RoleContext $role): array
    {
        return in_array($role->role, [Role::Buyer, Role::Seller, Role::Socialiser, Role::Community, Role::Agent], true) ? [new MenuItem('Property Card', '/property-card', 'card', 13)] : [];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class], 'card.dropped' => [OnCardDropped::class]];
    }

    public function boot(): void
    {
        Inertia::share('records', fn (): bool => auth()->user() !== null && app(Features::class)->enabled('module.records', auth()->user()));
    }

    public function commands(): array
    {
        return [Yearly::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('records:yearly')->timezone('Australia/Melbourne')->dailyAt('10:10')->onOneServer();
    }

    public function samples(): string
    {
        return RecordsSamples::class;
    }
}
