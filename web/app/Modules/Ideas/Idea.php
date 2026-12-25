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
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class Idea extends Model
{
    public const KINDS = ['idea' => 'Idea', 'issue' => 'Something is wrong', 'security' => 'Security'];

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'agency_id' => null, 'page' => null, 'device' => null, 'picture' => null, 'step' => 'new', 'first_id' => null, 'like_id' => null, 'answer' => null, 'size' => null, 'live_on' => null];

    protected function casts(): array
    {
        return ['step' => Step::class, 'picture' => 'array', 'stepped_at' => 'immutable_datetime', 'live_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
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

    /** @return Collection<int, self> everyone who told us the same, the first one first */
    public function same(): Collection
    {
        $first = $this->first_id ?? $this->id;

        return self::query()->with('user')->where(fn (Builder $any) => $any->whereKey($first)->orWhere('first_id', $first))->orderBy('id')->get();
    }
}
