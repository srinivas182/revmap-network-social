<?php

declare(strict_types=1);

namespace App\Modules\People;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $agency_id
 * @property string $name
 * @property string|null $address
 */
final class Office extends Model
{
    protected $guarded = [];

    protected $attributes = ['address' => null];
}
