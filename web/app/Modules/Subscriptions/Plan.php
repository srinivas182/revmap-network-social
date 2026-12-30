<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $summary
 * @property list<string> $points
 * @property list<string> $roles
 * @property int $monthly
 * @property int $yearly
 * @property int $trial_days
 * @property int|null $later_after
 * @property int|null $later_monthly
 * @property int|null $later_yearly
 * @property array{commission: int, levels: list<int>}|null $split
 * @property bool $is_on
 * @property int $position
 */
final class Plan extends Model
{
    protected $table = 'subscription_plans';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['points' => 'array', 'roles' => 'array', 'is_on' => 'boolean', 'split' => 'array', 'monthly' => 'integer', 'yearly' => 'integer', 'trial_days' => 'integer', 'later_after' => 'integer', 'later_monthly' => 'integer', 'later_yearly' => 'integer'];
    }
}
