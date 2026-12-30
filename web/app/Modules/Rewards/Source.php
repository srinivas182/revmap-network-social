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
 * @property array<string, mixed>|null $terms the percentages of the package, as they were on the day it was paid
 * @property-read RewardRule $rule
 * @property-read Collection<int, Reward> $rewards
 */
final class Source extends Model
{
    protected $table = 'reward_sources';

    protected $guarded = [];

    protected $attributes = ['back' => 0, 'is_disputed' => false, 'terms' => null];

    protected function casts(): array
    {
        return ['is_disputed' => 'boolean', 'paid_at' => 'immutable_datetime', 'terms' => 'array'];
    }

    /** @return BelongsTo<RewardRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RewardRule::class);
    }

    /** What divides this payment: the rule, with the percentages of the package when it has its own. */
    public function read(): Terms
    {
        return $this->terms === null ? $this->rule->read() : Terms::from($this->terms);
    }

    /** @return HasMany<Reward, $this> */
    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class)->orderBy('id');
    }

    /** The percents were counted from the price with GST. The GST then came out of the part of SRE. */
    public function withGst(): bool
    {
        $sre = $this->rewards->first(fn (Reward $one): bool => $one->who === Who::Sre);

        return $sre !== null && ($this->amount - $sre->amount) * 10000 > (10000 - $sre->share) * $this->amount * 1.05;
    }

    /** What was divided, in cents. */
    public function full(): int
    {
        return $this->shown($this->amount);
    }

    /** With GST when that is what the percents count from. To 5 cents, because half of a price has no odd cents. */
    public function shown(int $cents): int
    {
        return $this->withGst() ? (int) round($cents * 1.1 / 5) * 5 : $cents;
    }
}
