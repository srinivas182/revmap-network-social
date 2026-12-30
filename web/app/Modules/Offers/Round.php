<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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
 * @property string $method
 * @property string $type
 * @property CarbonImmutable|null $starts_at
 * @property list<int> $helpers
 * @property array<string, string|null>|null $legal
 * @property bool $has_clock
 * @property bool $tells
 * @property array<string, mixed>|null $options what the agent chose, read with Options::of()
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
    public const CONDITIONS = ['finance' => 'My loan is approved', 'building' => 'Building inspection', 'pest' => 'Pest inspection', 'sale' => 'My own home sells first'];

    public const METHODS = ['treaty' => 'Private treaty', 'tender' => 'Tender', 'interest' => 'Expression of interest'];

    /** How much a buyer has to give. */
    public const TYPES = ['interest' => 'Express interest', 'intent' => 'Show intent', 'serious' => 'Serious buyers'];

    protected $table = 'offer_rounds';

    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'options' => null, 'method' => 'treaty', 'type' => 'intent', 'starts_at' => null, 'helpers' => '[]', 'legal' => null, 'has_clock' => true, 'tells' => true, 'late_hours' => 2, 'may_lower' => false, 'may_return' => false, 'proposed_id' => null, 'chosen_id' => null, 'chosen_at' => null, 'chosen_by' => null, 'how' => null, 'told_end_at' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['terms' => 'array', 'options' => 'array', 'helpers' => 'array', 'legal' => 'encrypted:array', 'has_clock' => 'boolean', 'tells' => 'boolean', 'may_end_early' => 'boolean', 'may_lower' => 'boolean', 'may_return' => 'boolean', 'needs_id' => 'boolean', ...array_fill_keys(['starts_at', 'ends_at', 'first_end', 'chosen_at', 'told_end_at', 'closed_at', 'created_at'], 'immutable_datetime')];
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

    /** The countdown has not started: it waits for a number of offers. */
    public function waits(): bool
    {
        return $this->status === 'open' && ($this->options['starts'] ?? null) !== null;
    }

    /** Buyers can offer now. The clock decides, also when no task has run. */
    public function takesOffers(): bool
    {
        return $this->status === 'open' && ! $this->isSoon() && ($this->options['take'] ?? true) !== false && ($this->ends_at->isFuture() || ($this->options['after'] ?? false) === true);
    }

    /** Buyers follow the campaign, and nobody can offer. */
    public function isWatchOnly(): bool
    {
        return ($this->options['take'] ?? true) === false;
    }

    /** The agent ends it, not the clock. */
    public function isEndless(): bool
    {
        return ($this->options['endless'] ?? false) === true;
    }

    /** The agent stopped the clock for a while. The time that is left waits here, in seconds. */
    public function pausedFor(): ?int
    {
        $left = $this->options['paused'] ?? null;

        return $this->status === 'open' && $left !== null ? (int) $left : null;
    }

    /** How many buyers follow it, offers included. */
    public function buyers(): int
    {
        return DB::table('offer_buyers')->where('round_id', $this->id)->count();
    }

    public function register(int $userId): bool
    {
        return DB::table('offer_buyers')->insertOrIgnore(['round_id' => $this->id, 'user_id' => $userId, 'at' => now()]) > 0;
    }

    /** It is announced, and opens later. */
    public function isSoon(): bool
    {
        return $this->status === 'open' && $this->starts_at !== null && $this->starts_at->isFuture();
    }

    /** soon, takes, choosing, agreed, done or stopped */
    public function stage(): string
    {
        return $this->status === 'open' ? ($this->isSoon() ? 'soon' : ($this->ends_at->isFuture() ? 'takes' : 'choosing')) : $this->status;
    }

    public function step(string $kind, string $words, string $who, ?int $by = null, ?Offer $offer = null): void
    {
        Step::query()->create(['round_id' => $this->id, 'offer_id' => $offer?->id, 'by_id' => $by, 'who' => $who, 'kind' => $kind, 'words' => mb_substr($words, 0, 500), 'at' => now()]);
    }
}
