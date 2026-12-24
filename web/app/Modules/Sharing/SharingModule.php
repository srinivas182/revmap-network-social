<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

final class SharingModule extends Module
{
    public function key(): string
    {
        return 'sharing';
    }

    public function name(): string
    {
        return 'Share links';
    }

    public function description(): string
    {
        return 'Gives each member their own link to any page, and remembers who brought each visitor.';
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [] : [new MenuItem('My shares', '/shares', 'shares', 13)];
    }

    public function listeners(): array
    {
        return ['lead.won' => [OnLeadWon::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function bindings(): array
    {
        return [ShareTrail::class => Trail::class];
    }
}
