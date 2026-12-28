<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Schools;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class PlacesModule extends Module
{
    public function key(): string
    {
        return 'places';
    }

    public function name(): string
    {
        return 'Places';
    }

    public function description(): string
    {
        return 'Suburbs and addresses of Australia, from the official G-NAF Core file, all schools, and school zones.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('Addresses', '/admin/addresses', 'addresses', 24, StaffArea::Integrations), new MenuItem('Schools and zones', '/admin/schools', 'schools', 25, StaffArea::Integrations)];
    }

    public function commands(): array
    {
        return [LoadPlaces::class, LoadSchools::class, ForgetPlaceFiles::class];
    }

    public function bindings(): array
    {
        return [PlaceFinder::class => Places::class, Schools::class => SchoolZones::class];
    }

    public function listeners(): array
    {
        return ['integration.switched' => [OnDataSwitched::class]];
    }

    public function boot(): void
    {
        // One request for each few letters typed, so this allows more than a form does.
        RateLimiter::for('places', fn (Request $request): Limit => Limit::perMinute(240)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('places:tidy')->everyFiveMinutes()->onOneServer();
    }

    public function region(): string
    {
        return PlacesRegion::class;
    }

    public function samples(): string
    {
        return PlacesSamples::class;
    }
}
