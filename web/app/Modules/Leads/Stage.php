<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $board
 * @property string $name
 * @property string $kind
 * @property int $position
 * @property string $list ask or own
 */
final class Stage extends Model
{
    protected $table = 'lead_stages';

    protected $guarded = [];

    protected $attributes = ['kind' => 'open', 'list' => 'ask'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
