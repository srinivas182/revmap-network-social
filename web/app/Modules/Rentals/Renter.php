<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property array<string, mixed> $form
 * @property CarbonImmutable $used_at
 * @property CarbonImmutable $updated_at
 */
final class Renter extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['form' => 'encrypted:array', 'used_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
