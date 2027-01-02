<?php

declare(strict_types=1);

namespace App\Modules\Files;

use Illuminate\Database\Eloquent\Model;

/**
 * A file that was deleted while the store did not answer. It is deleted there as soon as it does.
 *
 * @property int $id
 * @property string $disk
 * @property string $path
 * @property bool $is_folder
 */
final class Goodbye extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'store_goodbyes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_folder' => 'boolean'];
    }
}
