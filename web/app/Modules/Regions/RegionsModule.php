<?php

declare(strict_types=1);

namespace App\Modules\Regions;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;

final class RegionsModule extends Module
{
    public function key(): string
    {
        return 'regions';
    }

    public function name(): string
    {
        return 'Regions';
    }

    public function description(): string
    {
        return 'Opens SRE region by region with one list of steps, first used for Geelong.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('Regions', '/admin/regions', 'regions', 16, StaffArea::People)];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('regions.agencies', 'Agencies before a region opens', 'A new region starts with this goal. Each region can have its own.', 'integer', 5, ['min:1', 'max:500'], normal: [3, 20]),
            new SettingDefinition('regions.homes', 'Homes before a region opens', 'For sale or for rent.', 'integer', 100, ['min:1', 'max:10000'], normal: [50, 500]),
            new SettingDefinition('regions.buyers', 'Buyers with an alert', 'People who asked to hear about homes in the region.', 'integer', 50, ['min:1', 'max:10000'], normal: [20, 500]),
            new SettingDefinition('regions.adverts', 'Local businesses', 'With an advert in the region.', 'integer', 3, ['min:1', 'max:500'], normal: [1, 20]),
        ];
    }
}
