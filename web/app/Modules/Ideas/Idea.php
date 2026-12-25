<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int|null $agency_id
 * @property string $role
 * @property string $kind
 * @property string $title
 * @property string $words
 * @property string|null $page
 * @property string|null $device
 * @property array{path: string, name: string}|null $picture
 * @property Step $step
 * @property CarbonImmutable $stepped_at
 * @property int|null $first_id
 * @property int|null $like_id
 * @property string|null $answer
 * @property string|null $size
 * @property CarbonImmutable|null $live_on
 * @property string|null $severity
 * @property int|null $helps
 * @property int|null $work
 * @property int|null $score
 * @property string|null $score_why
 * @property string|null $level
 * @property array{version: string, words: string, page: string|null, sees: string|null, mark: string, fails: int, by: string}|null $ship
 * @property CarbonImmutable|null $shipped_at
 * @property CarbonImmutable|null $watch_until
 * @property CarbonImmutable|null $back_at
 * @property string|null $back_why
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class Idea extends Model
{
    public const KINDS = ['idea' => 'Idea', 'issue' => 'Something is wrong', 'security' => 'Security', 'fault' => 'Found by our monitor'];

    /** What a person can send. The monitor sends the rest. */
    public const FROM_PEOPLE = ['idea', 'issue', 'security'];

    public const SEVERITIES = ['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'agency_id' => null, 'page' => null, 'device' => null, 'picture' => null, 'step' => 'new', 'first_id' => null, 'like_id' => null, 'answer' => null, 'size' => null, 'live_on' => null, 'severity' => null, 'helps' => null, 'work' => null, 'score' => null, 'score_why' => null, 'level' => null, 'ship' => null, 'shipped_at' => null, 'watch_until' => null, 'back_at' => null, 'back_why' => null];

    protected function casts(): array
    {
        return ['step' => Step::class, 'picture' => 'array', 'ship' => 'array', 'shipped_at' => 'immutable_datetime', 'watch_until' => 'immutable_datetime', 'back_at' => 'immutable_datetime', 'stepped_at' => 'immutable_datetime', 'live_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPrivate(): bool
    {
        return $this->kind === 'security';
    }

    /** An idea is judged by need. Everything else is judged by how bad it is. */
    public function isIdea(): bool
    {
        return $this->kind === 'idea';
    }

    /** @return Collection<int, self> everyone who told us the same, the first one first */
    public function same(): Collection
    {
        $first = $this->first_id ?? $this->id;

        return self::query()->with('user')->where(fn (Builder $any) => $any->whereKey($first)->orWhere('first_id', $first))->orderBy('id')->get();
    }
}
