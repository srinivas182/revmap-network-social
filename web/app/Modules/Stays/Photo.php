<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Files\Contracts\FileStore;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $stay_id
 * @property string $key
 * @property string $room
 * @property int $position
 * @property string $place
 * @property string $path
 * @property int $width
 * @property int $height
 */
final class Photo extends Model
{
    public const SIZES = ['s' => 640, 'l' => 2000];

    public const UPDATED_AT = null;

    protected $table = 'stay_photos';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::deleted(function (self $photo): void {
            foreach (array_keys(self::SIZES) as $size) {
                app(FileStore::class)->delete($photo->place, "{$photo->path}-{$size}.webp");
            }
        });
    }

    public function url(string $size): string
    {
        return app(FileStore::class)->url($this->place, "{$this->path}-{$size}.webp");
    }

    /** @return array{id: int, key: string, room: string, s: string, l: string, isSmall: bool} */
    public function view(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'room' => $this->room, 's' => $this->url('s'), 'l' => $this->url('l'), 'isSmall' => max($this->width, $this->height) < 1200 || min($this->width, $this->height) < 800];
    }
}
