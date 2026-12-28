<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The address file on its way from somebody's computer to us, piece by piece.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property int $size
 * @property int $got
 * @property string $states
 * @property string $status
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class PlaceFile extends Model
{
    protected $guarded = [];

    protected $attributes = ['got' => 0, 'status' => 'sending', 'note' => null];

    protected function casts(): array
    {
        return ['size' => 'integer', 'got' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** Never a name that somebody typed. */
    public function path(): string
    {
        return storage_path("app/places-in/{$this->id}.part");
    }

    public function stop(string $status, ?string $note): void
    {
        @unlink($this->path());
        $this->update(['status' => $status, 'note' => $note === null ? null : mb_substr($note, 0, 400)]);
    }
}
