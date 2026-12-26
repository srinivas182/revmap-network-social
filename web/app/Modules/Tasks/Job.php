<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One task of one person.
 *
 * @property int $id
 * @property int $for_user_id
 * @property int|null $by_user_id
 * @property int|null $agency_id
 * @property string $kind
 * @property string $title
 * @property string|null $details
 * @property string|null $about
 * @property string|null $link
 * @property CarbonImmutable|null $due_on
 * @property string|null $due_at
 * @property bool $is_urgent
 * @property string|null $repeats
 * @property list<array{text: string, done: bool}> $steps
 * @property CarbonImmutable|null $asked_at
 * @property CarbonImmutable|null $done_at
 * @property int|null $done_by
 * @property string|null $key
 * @property CarbonImmutable $created_at
 * @property-read User $person
 * @property-read User|null $giver
 */
final class Job extends Model
{
    public const REPEATS = ['day' => 'Every day', 'week' => 'Every week', 'month' => 'Every month'];

    protected $table = 'tasks';

    protected $guarded = [];

    protected $attributes = ['by_user_id' => null, 'agency_id' => null, 'kind' => 'own', 'details' => null, 'about' => null, 'link' => null, 'due_on' => null, 'due_at' => null, 'is_urgent' => false, 'repeats' => null, 'steps' => '[]', 'asked_at' => null, 'done_at' => null, 'done_by' => null, 'key' => null];

    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'is_urgent' => 'boolean', 'steps' => 'array', 'asked_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'for_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_user_id');
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'task_id')->orderBy('id');
    }

    /** Someone else gave it, so that person hears how it goes. */
    public function isGiven(): bool
    {
        return $this->by_user_id !== null && $this->by_user_id !== $this->for_user_id;
    }

    /** The day in Australia, not on the server. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now('Australia/Melbourne')->toDateString());
    }

    /** late, today, soon or some day; the lists on the page. */
    public function when(): string
    {
        return match (true) {
            $this->due_on === null => 'free', $this->due_on->lt(self::today()) => 'late', $this->due_on->eq(self::today()) => 'today', default => 'soon',
        };
    }

    /**
     * The most urgent first: late, then today by the clock, then later days, then without a day.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function inOrder(Builder $query): Builder
    {
        return $query->orderByRaw('due_on asc nulls last')->orderByDesc('is_urgent')->orderByRaw('due_at asc nulls last')->orderBy('id');
    }
}
