<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $bill_id
 * @property int $line_id
 * @property int $rule_id
 * @property string $kind
 * @property int|null $subject_id
 * @property string $about
 * @property int $payer_id
 * @property int|null $user_id the person who bought it
 * @property int|null $agency_id
 * @property int $amount
 * @property int $back
 * @property bool $is_disputed
 * @property CarbonImmutable $paid_at
 * @property-read RewardRule $rule
 * @property-read Collection<int, Reward> $rewards
 */
final class Source extends Model
{
    protected $table = 'reward_sources';

    protected $guarded = [];

    protected $attributes = ['back' => 0, 'is_disputed' => false];

    protected function casts(): array
    {
        return ['is_disputed' => 'boolean', 'paid_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<RewardRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RewardRule::class);
    }

    /** @return HasMany<Reward, $this> */
    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class)->orderBy('id');
    }
}
