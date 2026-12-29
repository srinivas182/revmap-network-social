<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one person in a pilot agency found one day.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property CarbonImmutable $day
 * @property int $mood 1 bad, 2 fine, 3 good
 * @property string|null $words
 * @property list<array{at: string, mood: int, words: string|null}>|null $before what they said before a change
 * @property string|null $answer
 * @property int|null $answered_by
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
final class PilotDay extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['day' => 'immutable_date', 'mood' => 'integer', 'before' => 'array', 'answered_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
