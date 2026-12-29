<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A round that is not open yet.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $user_id
 * @property array<string, mixed> $data
 * @property CarbonImmutable $updated_at
 */
final class Plan extends Model
{
    protected $table = 'offer_plans';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'updated_at' => 'immutable_datetime'];
    }
}
