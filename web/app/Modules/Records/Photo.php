<?php

declare(strict_types=1);

namespace App\Modules\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * A photo of a room, of a label, or a receipt. Encrypted, and never on a public address.
 *
 * @property int $id
 * @property int $record_id
 * @property int|null $room_id
 * @property string $key
 * @property string $kind photo, label, receipt, or loose: sent with many others, and in no room yet
 * @property int $position
 * @property bool $by_ai
 * @property string|null $name
 * @property string $mime
 * @property string $path
 * @property string|null $small
 * @property string|null $by who added it, when it was not the owner
 * @property int|null $helper_id
 * @property bool $is_new from a helper, and the owner has not decided
 * @property CarbonImmutable $created_at
 */
final class Photo extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'record_photos';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_new' => 'boolean', 'by_ai' => 'boolean', 'position' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::deleted(fn (self $photo) => Storage::disk('local')->delete(array_filter([$photo->path, $photo->small])));
    }

    public function bytes(bool $isSmall = false): string
    {
        return Crypt::decryptString((string) Storage::disk('local')->get($isSmall && $this->small !== null ? $this->small : $this->path));
    }

    /** At the end of a room. Null is the front of the home. */
    public function placeIn(?Room $room, bool $isByAi = false): void
    {
        $last = (int) self::query()->where(['record_id' => $this->record_id, 'room_id' => $room?->id, 'kind' => 'photo'])->max('position');
        // A pin of an appliance stands on the photo of its own room only.
        $this->room_id === $room?->id || Thing::query()->where('photo_id', $this->id)->update(['photo_id' => null, 'spot_x' => null, 'spot_y' => null]);
        $this->update(['room_id' => $room?->id, 'kind' => 'photo', 'position' => $last + 1, 'by_ai' => $isByAi]);
    }

    /** @return array<string, mixed> */
    public function view(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'room' => $this->room_id, 'kind' => $this->kind, 'name' => $this->name, 'isPicture' => str_starts_with($this->mime, 'image/'), 'by' => $this->by, 'isNew' => $this->is_new ?? false, 'byAi' => $this->by_ai ?? false, 'at' => $this->created_at->toIso8601String()];
    }
}
