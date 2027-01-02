<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Files\Contracts\FileStore;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $listing_id
 * @property string $kind photo or floorplan
 * @property string|null $source where it came from; "upload:" for a file sent to us
 * @property string $source_key
 * @property int $position
 * @property string|null $caption
 * @property string|null $room what it shows, one of PhotoRooms::NAMES
 * @property bool $by_ai AI chose the room, and no person looked yet
 * @property string|null $hint what AI would write under it, for the agent alone
 * @property string $status
 * @property int $tries
 * @property string|null $error
 * @property string|null $place
 * @property string|null $path
 * @property int|null $width
 * @property int|null $height
 */
final class Media extends Model
{
    public const SIZES = ['s' => 480, 'm' => 960, 'l' => 1920];

    protected $table = 'listing_media';

    protected $guarded = [];

    protected $attributes = ['status' => 'waiting', 'tries' => 0, 'position' => 0, 'caption' => null, 'room' => null, 'by_ai' => false, 'hint' => null, 'error' => null, 'place' => null, 'path' => null, 'width' => null, 'height' => null];

    /** @return array<string, mixed> for a page */
    public function toView(FileStore $files): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'status' => $this->status, 'caption' => $this->caption, 'room' => $this->room, 'error' => $this->error, 'width' => $this->width, 'height' => $this->height,
            'words' => implode('. ', array_filter([$this->room === 'Other' ? null : $this->room, $this->caption])) ?: null,
            'urls' => $this->path === null || $this->place === null ? null : array_map(fn (string $size): string => $files->url((string) $this->place, "{$this->path}-{$size}.webp"), ['s' => 's', 'm' => 'm', 'l' => 'l']),
        ];
    }

    /** @return array<string, mixed> for the agent, who may change it */
    public function toEdit(FileStore $files): array
    {
        return [...$this->toView($files), 'byAi' => $this->by_ai, 'hint' => $this->hint];
    }

    protected function casts(): array
    {
        return ['by_ai' => 'boolean'];
    }
}
