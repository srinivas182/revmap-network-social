<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property Kind $kind
 * @property string $part
 * @property string $key
 * @property int|null $listing_id
 * @property array<string, mixed> $data
 * @property CarbonImmutable|null $seen_at
 * @property CarbonImmutable|null $shared_at
 * @property CarbonImmutable $created_at
 */
final class Moment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => Kind::class, 'data' => 'array', 'seen_at' => 'immutable_datetime', 'shared_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
