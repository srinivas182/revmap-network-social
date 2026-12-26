<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Known\Known;
use App\Platform\Known\ProvidesKnown;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;

final readonly class KnownLeads implements ProvidesKnown
{
    public function __construct(private Board $board, private Features $features, private Settings $settings) {}

    public function known(User $user, RoleContext $role): array
    {
        if (! in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser], true) || ! $role->can(Permission::Leads) || ! $this->features->enabled('leads.on', $user)) {
            return [];
        }

        $months = (int) $this->settings->get('leads.keep-months');

        return array_values($this->board->leads($user)->whereNull('cleared_at')->where(fn ($some) => $some->whereNotNull('email')->orWhereNotNull('phone'))->orderByDesc('id')->limit(300)->get()
            // The same day on which the lead itself loses its details.
            ->map(fn (Lead $one): Known => new Known($one->name, $one->email, $one->phone, $role->role === Role::Advertiser ? 'other' : 'buyer', 'Your leads', $one->created_at->addMonths($months)))->all());
    }
}
