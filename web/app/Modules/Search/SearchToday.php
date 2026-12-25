<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

/** What a buyer comes for: homes they saved, and homes like those. */
final readonly class SearchToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private HomeLists $lists) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Buyer) {
            return [];
        }

        $saved = count($this->lists->saved($user->id));
        $searches = SavedSearch::query()->where('user_id', $user->id)->count();

        return [
            new Kpi('Homes you saved', number_format($saved), $saved === 0 ? 'Press the heart on a home' : 'In your folders', 'plain', '/saved', order: 1),
            new Kpi('Saved searches', number_format($searches), $searches === 0 ? 'We tell you when one fits' : 'We tell you at once', 'plain', '/saved', order: 2),
        ];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        return [];
    }

    public function panels(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Buyer) {
            return [];
        }

        $saved = $this->lists->saved($user->id);
        $homes = $saved === [] ? [] : $this->lists->toShare($saved, $saved, 4);

        return $homes === [] ? [new Panel('New on the market', 'homes', homes: $this->lists->newest(4), action: 'Search', href: '/search', order: 1)] : [new Panel('Homes like those you saved', 'homes', homes: $homes, action: 'Search', href: '/search', order: 1)];
    }
}
