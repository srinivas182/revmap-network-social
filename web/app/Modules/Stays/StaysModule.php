<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Stays\Contracts\StayPages;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;

final class StaysModule extends Module
{
    public function key(): string
    {
        return 'stays';
    }

    public function name(): string
    {
        return 'Stays';
    }

    public function description(): string
    {
        return 'Homes for a holiday. SRE advertises them for a fixed fee a month. Guests book and pay with the owner.';
    }

    public function settings(): array
    {
        return [new SettingDefinition('stays.number-states', 'States where a stay needs a registration number', 'With a comma between them, such as NSW,WA. Without the number a home there cannot go live.', 'text', 'NSW,WA', ['max:40', 'regex:/^[A-Z]{2,3}(,\s?[A-Z]{2,3})*$/'])];
    }

    public function menuFor(RoleContext $role): array
    {
        return match ($role->role) {
            Role::Host => [new MenuItem('My stays', '/host', 'stays', 10)],
            Role::Guest => [new MenuItem('My trips', '/trips', 'stays', 10)],
            Role::Admin => [new MenuItem('Stays', '/admin/stays', 'stays', 17, StaffArea::Listings)],
            default => [],
        };
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function bindings(): array
    {
        return [StayPages::class => Pages::class];
    }

    public function work(): string
    {
        return StaysWork::class;
    }

    public function samples(): string
    {
        return StaysSamples::class;
    }
}
