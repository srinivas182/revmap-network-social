<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A question to the owner of a stay, and the answer.
 *
 * @property int $id
 * @property int $stay_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $email only for people without an account
 * @property string $words
 * @property string|null $answer
 * @property bool $is_open everybody reads the answer on the page, without the name of who asked
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable|null $closed_at the owner needs no answer for it
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable $created_at
 * @property-read Stay $stay
 * @property-read User|null $user
 */
final class StayQuestion extends Model
{
    protected $guarded = [];

    protected $attributes = ['is_open' => false];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'answered_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<self> what waits for the owner */
    public static function waiting(): Builder
    {
        return self::query()->whereNull('answered_at')->whereNull('closed_at');
    }

    /** @return Builder<self> what everybody may read on the page of this stay, the newest first */
    public static function shown(int $stayId): Builder
    {
        return self::query()->where(['stay_id' => $stayId, 'is_open' => true])->whereNotNull('answered_at')->orderByDesc('answered_at')->orderByDesc('id');
    }

    public function firstName(): string
    {
        return Str::before(trim($this->name), ' ');
    }
}
