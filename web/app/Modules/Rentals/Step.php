<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $step
 * @property string|null $words
 * @property CarbonImmutable $at
 */
final class Step extends Model
{
    public $timestamps = false;

    protected $table = 'rental_steps';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['at' => 'immutable_datetime'];
    }
}
