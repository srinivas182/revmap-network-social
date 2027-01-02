<?php

declare(strict_types=1);

namespace App\Modules\Files;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * How far the copy of one folder is.
 *
 * @property string $disk
 * @property int $files all files that belong in the store
 * @property int $copied of these, how many are there with the same size
 * @property int $freed how many are only there
 * @property int|null $bytes
 * @property string|null $wants copy, free or back: what someone pressed, until it is done
 * @property string|null $wrong
 * @property CarbonImmutable|null $looked_at when new files were last looked for
 * @property CarbonImmutable|null $done_at when every file was compared
 */
final class StoreState extends Model
{
    protected $table = 'store_states';

    protected $primaryKey = 'disk';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $attributes = ['files' => 0, 'copied' => 0, 'freed' => 0, 'bytes' => 0, 'wants' => null, 'wrong' => null, 'looked_at' => null, 'done_at' => null];

    protected function casts(): array
    {
        return ['files' => 'integer', 'copied' => 'integer', 'freed' => 'integer', 'bytes' => 'integer', 'looked_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime'];
    }

    public static function of(string $disk): self
    {
        return self::query()->find($disk) ?? new self(['disk' => $disk]);
    }
}
