<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody says that something is wrong with a stay. A person at SRE reads it.
 *
 * @property int $id
 * @property int $stay_id
 * @property int|null $user_id
 * @property int|null $review_id
 * @property string $why
 * @property string|null $words
 * @property CarbonImmutable|null $done_at
 * @property int|null $done_by
 * @property CarbonImmutable $created_at
 * @property-read Stay $stay
 * @property-read Review|null $review
 */
final class Report extends Model
{
    public const WHY = ['fake' => 'It is not a real home, or not theirs to let', 'wrong' => 'The price or the facts are wrong', 'photos' => 'The photos are not of this home', 'money' => 'They asked for money in a strange way', 'unfair' => 'It treats people unfairly', 'other' => 'Something else'];

    public const UPDATED_AT = null;

    protected $table = 'stay_reports';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['done_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Review, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    public function reason(): string
    {
        return ($this->review_id === null ? self::WHY[$this->why] ?? null : Review::WHY[$this->why] ?? null) ?? $this->why;
    }

    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }
}
