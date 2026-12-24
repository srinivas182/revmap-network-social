<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;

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
        return 'Four marked advert spots on each property page, by postcode. Buying a spot opens in sprint 7.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('Adverts', '/admin/adverts', 'adverts', 19, StaffArea::Adverts)];
    }

    public function bindings(): array
    {
        return [AdvertSpots::class => Adverts::class];
    }
}
