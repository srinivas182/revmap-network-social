<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $kind identity or income
 * @property string $label
 * @property array{path: string, name: string, mime: string, size: int} $file
 */
final class Paper extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'renter_papers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['file' => 'encrypted:array'];
    }
}
