<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

/** For people who share: how far their links came. Everyone else sees it on My shares. */
final readonly class SharingToday implements ProvidesPanels, ProvidesToday
{
    private const STEPS = ['opened' => 'Opened', 'asked' => 'Asked an agent', 'booked' => 'Booked a visit', 'came' => 'Came to see it', 'bought' => 'Bought'];

    public function __construct(private ShareTrail $trail, private Features $features, private HomeLists $lists) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Socialiser || ! $this->mayUse($user, $role)) {
            return [];
        }

        $mine = $this->trail->numbers($user->id);
        $trend = array_column(Panel::days($mine['days'], 14), 'value');

        return [
            new Kpi('People came', number_format($mine['steps']['opened'] ?? 0), 'Through your links', 'plain', '/shares', $trend, 1),
            new Kpi('Links you shared', number_format($mine['links']), 'Homes and pages', 'plain', '/shares', order: 2),
        ];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        return [];
    }

    public function panels(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $homes = new Panel('Good homes to share now', 'homes', homes: $this->lists->toShare($this->trail->homes($user->id, 60), [], 4), action: 'Share and earn', href: '/share', order: 9);

        if ($role->role === Role::Community) {
            return [$homes];
        }

        $steps = $this->trail->numbers($user->id)['steps'];

        return [
            new Panel('How far people came', 'bars', array_map(fn (string $key, string $label): array => ['label' => $label, 'value' => (int) ($steps[$key] ?? 0)], array_keys(self::STEPS), self::STEPS), note: 'through your links', action: 'My shares', href: '/shares', order: 8),
            $homes,
        ];
    }

    private function mayUse(User $user, RoleContext $role): bool
    {
        return in_array($role->role, [Role::Socialiser, Role::Community], true) && $this->features->enabled('module.sharing', $user);
    }
}
