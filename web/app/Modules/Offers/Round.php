<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $listing_id
 * @property int|null $opened_by
 * @property string $status
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable $first_end
 * @property int $late_minutes
 * @property int $late_hours
 * @property bool $may_lower
 * @property bool $may_return
 * @property bool $may_end_early
 * @property string $shows
 * @property bool $needs_id
 * @property array{deposit: int, days: int, conditions: list<string>, note: string|null} $terms
 * @property int|null $proposed_id
 * @property int|null $chosen_id
 * @property CarbonImmutable|null $chosen_at
 * @property int|null $chosen_by
 * @property string|null $how
 * @property CarbonImmutable|null $told_end_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, Offer> $offers
 * @property-read Collection<int, Step> $steps
 */
final class Round extends Model
{
    public const CONDITIONS = ['finance' => 'My loan is approved', 'building' => 'Building and pest check', 'sale' => 'My own home sells first'];

    protected $table = 'offer_rounds';

    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'late_hours' => 2, 'may_lower' => false, 'may_return' => false, 'proposed_id' => null, 'chosen_id' => null, 'chosen_at' => null, 'chosen_by' => null, 'how' => null, 'told_end_at' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['terms' => 'array', 'may_end_early' => 'boolean', 'may_lower' => 'boolean', 'may_return' => 'boolean', 'needs_id' => 'boolean', ...array_fill_keys(['ends_at', 'first_end', 'chosen_at', 'told_end_at', 'closed_at', 'created_at'], 'immutable_datetime')];
    }

    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class)->orderBy('number');
    }

    /** @return HasMany<Step, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(Step::class)->orderBy('id');
    }

    /** Buyers can offer now. The clock decides, also when no task has run. */
    public function takesOffers(): bool
    {
        return $this->status === 'open' && $this->ends_at->isFuture();
    }

    /** takes, choosing, agreed, done or stopped */
    public function stage(): string
    {
        return $this->status === 'open' ? ($this->ends_at->isFuture() ? 'takes' : 'choosing') : $this->status;
    }

    public function step(string $kind, string $words, string $who, ?int $by = null, ?Offer $offer = null): void
    {
        Step::query()->create(['round_id' => $this->id, 'offer_id' => $offer?->id, 'by_id' => $by, 'who' => $who, 'kind' => $kind, 'words' => mb_substr($words, 0, 500), 'at' => now()]);
    }
}
