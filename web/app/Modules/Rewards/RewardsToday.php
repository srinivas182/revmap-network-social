<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Roles\RoleContext;

final class RewardsToday implements ProvidesToday
{
    public function __construct(private readonly Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        $sum = $this->features->enabled('rewards.on', $user) ? Reward::query()->toBase()->where('user_id', $user->id)->selectRaw("coalesce(sum(amount - back) filter (where status = 'ready'), 0) as ready, coalesce(sum(amount - back) filter (where status in ('waiting', 'check')), 0) as pending, count(*) as total")->first() : null;

        return $sum === null || $sum->total === 0 ? [] : [new Kpi('My rewards', Reward::money((int) $sum->ready), Reward::money((int) $sum->pending).' pending', 'good', '/rewards', order: 60)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        return [];
    }
}
