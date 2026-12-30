<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $source_id
 * @property int|null $parent_id
 * @property Who $who
 * @property int|null $user_id
 * @property int $share
 * @property int $amount
 * @property int $back
 * @property int|null $rest the part that can go back with unused days
 * @property string $status
 * @property string|null $before what it was before everything went back
 * @property list<string> $why
 * @property list<string> $flags
 * @property CarbonImmutable|null $ready_on
 * @property CarbonImmutable|null $ready_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $reason
 * @property string|null $asked_words why the member does not agree with a no
 * @property CarbonImmutable|null $asked_at
 * @property CarbonImmutable|null $asked_done_at
 * @property CarbonImmutable $created_at
 * @property-read Source $source
 * @property-read User|null $user
 * @property-read User|null $decider
 */
final class Reward extends Model
{
    public const STATES = ['waiting' => 'Pending', 'check' => 'Being checked', 'ready' => 'Ready', 'cancelled' => 'Cancelled', 'kept' => 'Kept by SRE', 'divided' => 'Divided'];

    protected $guarded = [];

    protected $attributes = ['parent_id' => null, 'user_id' => null, 'back' => 0, 'rest' => null, 'before' => null, 'why' => '[]', 'flags' => '[]', 'ready_on' => null, 'ready_at' => null, 'decided_by' => null, 'decided_at' => null, 'reason' => null, 'asked_words' => null, 'asked_at' => null, 'asked_done_at' => null];

    protected function casts(): array
    {
        return ['who' => Who::class, 'why' => 'array', 'flags' => 'array', ...array_fill_keys(['ready_on', 'ready_at', 'decided_at', 'asked_at', 'asked_done_at', 'created_at'], 'immutable_datetime')];
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** A no by a person can be asked about once, for 30 days. A refund cannot. */
    public function mayAsk(): bool
    {
        return $this->status === 'cancelled' && $this->before === null && $this->asked_at === null && $this->decided_at !== null && $this->decided_at->gt(now()->subDays(30));
    }

    /** What the percent of this reward was counted from, in cents. The part for the listing and the part for the days each have their own. */
    public function pot(): int
    {
        $all = (int) $this->source->rewards->filter(fn (Reward $one): bool => $one->who === $this->who && $one->user_id === $this->user_id)->sum('amount');

        return (int) round($this->source->full() * ($all > 0 ? $this->amount / $all : 1));
    }

    /** What is left after refunds. */
    public function left(): int
    {
        return $this->amount - $this->back;
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
