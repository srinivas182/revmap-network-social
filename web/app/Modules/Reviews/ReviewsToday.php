<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

final readonly class ReviewsToday implements ProvidesToday
{
    public function __construct(private Features $features, private Stars $stars) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Agent || ! $this->features->enabled('module.reviews', $user)) {
            return [];
        }

        $numbers = $this->stars->numbers($user->id);

        return $numbers['average'] === null ? [] : [new Kpi('My stars', number_format($numbers['average'], 1).' of 5', $numbers['count'].' '.($numbers['count'] === 1 ? 'review' : 'reviews'), $numbers['average'] >= 4 ? 'good' : 'plain', '/reviews', order: 40)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Agent || ! $this->features->enabled('module.reviews', $user)) {
            return [];
        }

        return array_values(Review::query()->live()->where('agent_id', $user->id)->whereNull('reply')->where('created_at', '>', now()->subDays(30))->orderBy('stars')->limit(2)->get()->map(fn (Review $one): Task => new Task("Answer the review of {$one->name}", "{$one->stars} of 5 stars. ".mb_substr($one->words ?? 'No words.', 0, 90), 'Answer', '/reviews', $one->stars < 3 ? 'warn' : 'info', $one->stars < 3 ? 2 : 5))->all());
    }
}
