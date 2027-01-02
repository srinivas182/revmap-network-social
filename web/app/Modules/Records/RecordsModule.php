<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Modules\Records\Contracts\OwnHomes;
use App\Platform\Features\Feature;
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

    public function features(): array
    {
        return [new Feature(Sorter::SWITCH, 'AI sorts the photos of a Property Card', 'After the owner says so, AI looks at new photos and puts each one into its room. It sees the photos only: no address and no names. The owner can move each photo.'), new Feature('records.soldly', 'Property Cards from Soldly', 'A seller on Soldly sends their card here with one yes, and takes it with their own sign-in. Needs the Soldly keys in Integrations.')];
    }

    public function bindings(): array
    {
        return [OwnHomes::class => MyHomes::class];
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
        return [Yearly::class, Tidy::class, Warranties::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('records:yearly')->timezone('Australia/Melbourne')->dailyAt('10:10')->onOneServer();
        $schedule->command('records:warranties')->timezone('Australia/Melbourne')->dailyAt('10:20')->onOneServer();
        $schedule->command('records:tidy')->timezone('Australia/Melbourne')->dailyAt('03:50')->onOneServer();
    }

    public function samples(): string
    {
        return RecordsSamples::class;
    }
}
