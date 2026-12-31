<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $listing_id
 * @property string $kind
 * @property int|null $user_id
 * @property int|null $bill_id
 * @property string $name
 * @property int $paid
 * @property int|null $raise whole dollars on top of the SNB; null for a boost by the day
 * @property int|null $base the SNB before the first raise, in whole dollars
 * @property string $postcode
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property array{place: int|null, of: int|null, people: float, asks: float, days: int} $before
 * @property int|null $again_of
 * @property bool $is_owed paid, but the home had gone
 * @property CarbonImmutable|null $told_at
 * @property string|null $ended_why
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class Boost extends Model
{
    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'bill_id' => null, 'paid' => 0, 'again_of' => null, 'told_at' => null, 'ended_why' => null, 'is_owed' => false, 'raise' => null, 'base' => null];

    protected function casts(): array
    {
        return ['before' => 'array', ...array_fill_keys(['starts_at', 'ends_at', 'told_at', 'created_at'], 'immutable_datetime')];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<self> */
    public static function live(): Builder
    {
        return self::query()->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }

    /** A raise stays until the home is sold or withdrawn, unless HQ set a number of days. */
    public static function always(): CarbonImmutable
    {
        return CarbonImmutable::parse('2999-12-31', 'UTC');
    }

    public function hasEnd(): bool
    {
        return $this->ends_at->year < 2900;
    }

    public function isLive(): bool
    {
        return $this->starts_at->isPast() && $this->ends_at->isFuture();
    }
}
