<?php

declare(strict_types=1);

namespace App\Modules\People;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property int $check_id
 * @property string $kind licence, id or proof
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property string $path
 * @property-read Check $check
 */
final class CheckDocument extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return BelongsTo<Check, $this> */
    public function check(): BelongsTo
    {
        return $this->belongsTo(Check::class);
    }
}
