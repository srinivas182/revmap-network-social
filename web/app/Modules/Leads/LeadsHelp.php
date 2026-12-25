<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;

final readonly class LeadsHelp implements ProvidesHelp
{
    public function __construct(private Board $board, private CurrentRole $current, private Features $features, private Settings $settings) {}

    public function signs(User $user, RoleContext $role): array
    {
        // The board belongs to the role on the screen, so there is nothing to say by the clock.
        if ($this->current->get()?->id !== $role->id || ! in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser, Role::Seller], true) || ! $role->can(Permission::Leads) || ! $this->features->enabled('leads.on', $user)) {
            return [];
        }

        $hours = (int) $this->settings->get('leads.late-hours');
        $late = $this->board->leads($user)->unanswered()->where('created_at', '<', now()->subHours($hours));
        $total = (clone $late)->count();
        $first = $total === 0 ? null : $late->orderBy('created_at')->first();

        return $first === null ? [] : [new Sign('leads.late', $total === 1 ? "{$first->name} waits too long" : "{$total} people wait too long", "Nobody answered them within {$hours} hours. Start with the one who waits longest.", [['Late', (string) $total], ['Waits longest', "{$first->name}, since {$first->created_at->setTimezone('Australia/Melbourne')->format('j M, g:i a')}"]], '/leads?show=late', 'Answer them', 'bad', 1)];
    }

    public function topics(User $user, RoleContext $role): array
    {
        return [];
    }
}
