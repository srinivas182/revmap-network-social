<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * A photo that a buyer took for themselves. Encrypted, and never on a public address.
 *
 * @property int $id
 * @property int $check_id
 * @property string $key
 * @property string|null $item
 * @property string $path
 */
final class CheckPhoto extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'home_check_photos';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::deleted(fn (self $photo) => Storage::disk('local')->delete($photo->path));
    }

    public function bytes(): string
    {
        return Crypt::decryptString((string) Storage::disk('local')->get($this->path));
    }
}
