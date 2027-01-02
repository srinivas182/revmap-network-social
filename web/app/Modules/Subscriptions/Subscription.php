<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $agency_id
 * @property int $plan_id
 * @property string $cycle
 * @property string $status
 * @property CarbonImmutable $trial_until
 * @property CarbonImmutable|null $paid_until
 * @property CarbonImmutable|null $started_on
 * @property bool $stops
 * @property string|null $wants
 * @property int|null $wants_cents
 * @property string|null $next_cycle
 * @property int|null $told_days
 * @property CarbonImmutable|null $tried_on
 * @property CarbonImmutable $created_at
 * @property-read Plan $plan
 * @property-read User $user
 */
final class Subscription extends Model
{
    public const STATES = ['trial' => 'Free days', 'active' => 'Paid', 'late' => 'Payment failed', 'over' => 'Not paid'];

    protected $guarded = [];

    protected $attributes = ['cycle' => 'month', 'status' => 'trial', 'paid_until' => null, 'started_on' => null, 'stops' => false, 'told_days' => null, 'tried_on' => null, 'agency_id' => null, 'wants' => null, 'wants_cents' => null, 'next_cycle' => null];

    protected function casts(): array
    {
        return ['stops' => 'boolean', 'told_days' => 'integer', 'wants_cents' => 'integer', ...array_fill_keys(['trial_until', 'paid_until', 'started_on', 'tried_on'], 'immutable_date'), 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now('Australia/Melbourne')->toDateString());
    }

    /** The last day that is free or paid. */
    public function until(): CarbonImmutable
    {
        return $this->paid_until !== null && $this->paid_until->gt($this->trial_until) ? $this->paid_until : $this->trial_until;
    }

    /** From month to year on the same day: the days that are paid already come off the price of the year. */
    /** The next payment comes from the same card, so there is nothing to press. */
    public function renews(): bool
    {
        return $this->status === 'active' && ! $this->stops && $this->until()->gt(self::today());
    }

    public function mayGoYearly(): bool
    {
        return $this->status === 'active' && $this->cycle === 'month' && $this->paid_until !== null && $this->paid_until->gt(self::today());
    }

    /** @return array{pay: int, credit: int, from: CarbonImmutable} from: free days are never lost, so the year begins after them */
    public function yearly(): array
    {
        $today = self::today();
        $from = $this->trial_until->gt($today) ? $this->trial_until : $today;
        $left = max(0, (int) $from->diffInDays($this->until()));
        $year = $this->price('year');
        $credit = min($year - 50, (int) round($left * $this->price('month') * 12 / 365));

        return ['pay' => $year - $credit, 'credit' => $credit, 'from' => $from];
    }

    /** What the next payment is, in cents. The later price counts from the day of the first payment. */
    public function price(string $cycle, ?CarbonImmutable $on = null): int
    {
        $plan = $this->plan;
        $isLater = $plan->later_after !== null && $this->started_on !== null && $this->started_on->addDays($plan->later_after)->lte($on ?? self::today());

        return $cycle === 'year' ? (int) ($isLater ? $plan->later_yearly ?? $plan->yearly : $plan->yearly) : (int) ($isLater ? $plan->later_monthly ?? $plan->monthly : $plan->monthly);
    }
}
