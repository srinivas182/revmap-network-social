<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Adverts\Contracts\SiteBanners;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class AdvertsModule extends Module
{
    public function key(): string
    {
        return 'adverts';
    }

    public function name(): string
    {
        return 'Local adverts';
    }

    public function description(): string
    {
        return 'Four marked advert spots on each property page, by postcode. Local businesses buy them, and SRE approves each one.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            $role->role === Role::Admin => [new MenuItem('Adverts', '/admin/adverts', 'adverts', 19, StaffArea::Adverts), new MenuItem('Banners of SRE', '/admin/adverts/banners', 'adverts', 19, StaffArea::Adverts)],
            $role->role === Role::Advertiser && app(Features::class)->enabled('billing.on', auth()->user()) => [new MenuItem('My adverts', '/my-adverts', 'adverts', 15)],
            default => [],
        };
    }

    public function listeners(): array
    {
        return ['billing.paid' => [OnPaid::class], 'billing.dropped' => [OnDropped::class]];
    }

    public function commands(): array
    {
        return [Daily::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('adverts:daily')->dailyAt('09:10')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function today(): string
    {
        return AdvertsToday::class;
    }

    public function overview(): string
    {
        return AdvertsOverview::class;
    }

    public function bindings(): array
    {
        return [AdvertSpots::class => Adverts::class, SiteBanners::class => Banners::class];
    }

    public function settings(): array
    {
        return [new SettingDefinition('adverts.check-hours', 'Check adverts within this many hours', 'An advert starts later when we are late, and keeps all its days.', 'integer', 24, ['min:1', 'max:120']),
            new SettingDefinition('adverts.bundle-from', 'Postcodes from which many adverts cost less', 'Bought together, with the same words.', 'integer', 3, ['min:2', 'max:20'], normal: [3, 10]),
            new SettingDefinition('adverts.bundle-percent', 'Percent off for many postcodes together', 'Zero is no discount.', 'integer', 10, ['min:0', 'max:50'], normal: [0, 20]),
            new SettingDefinition('adverts.may-renew', 'An advert can go on by itself', 'The person chooses it. We say the price a week before, and never take more.', 'boolean', true)];
    }

    public function work(): string
    {
        return AdvertsWork::class;
    }

    public function help(): string
    {
        return AdvertsHelp::class;
    }

    public function region(): string
    {
        return AdvertsRegion::class;
    }

    public function samples(): string
    {
        return AdvertsSamples::class;
    }
}
