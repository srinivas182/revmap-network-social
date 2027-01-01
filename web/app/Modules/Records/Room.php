<?php

declare(strict_types=1);

namespace App\Modules\Records;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $record_id
 * @property string $kind
 * @property string|null $name
 * @property int $position
 * @property float|null $long_m
 * @property float|null $wide_m
 * @property float|null $area_m2
 * @property float|null $ceiling_m
 * @property string|null $floor
 * @property string|null $walls
 * @property string|null $ceiling
 * @property string|null $bench
 * @property string|null $heating
 * @property string|null $window_type
 * @property string|null $window_cover
 * @property string|null $window_size
 * @property bool|null $window_locks
 * @property string|null $storage
 * @property list<array{name: string, value: string}> $extras
 * @property string|null $notes
 * @property array{by: string, before: array<string, mixed>}|null $changed by a helper, until the owner decides
 */
final class Room extends Model
{
    /** What someone fills in. */
    public const FACTS = ['kind', 'name', 'long_m', 'wide_m', 'area_m2', 'ceiling_m', 'floor', 'walls', 'ceiling', 'bench', 'heating', 'window_type', 'window_cover', 'window_size', 'window_locks', 'storage', 'extras', 'notes'];

    protected $table = 'record_rooms';

    protected $guarded = [];

    protected $attributes = ['extras' => '[]', 'position' => 0];

    protected function casts(): array
    {
        return ['long_m' => 'float', 'wide_m' => 'float', 'area_m2' => 'float', 'ceiling_m' => 'float', 'window_locks' => 'boolean', 'extras' => 'array', 'changed' => 'array', 'position' => 'integer'];
    }

    public function title(): string
    {
        return $this->name ?? $this->kind;
    }

    /** The floor area: typed, or from how long and wide it is. */
    public function area(): ?float
    {
        return $this->area_m2 ?? ($this->long_m !== null && $this->wide_m !== null ? round($this->long_m * $this->wide_m, 1) : null);
    }

    /**
     * What is still missing, the most useful first.
     *
     * @param  Collection<int, Photo>  $photos  of the whole home
     * @return list<string>
     */
    public function missing(Collection $photos): array
    {
        return array_keys(array_filter(['a photo' => ! $photos->contains(fn (Photo $one): bool => $one->room_id === $this->id && $one->kind === 'photo'), 'the size' => $this->area() === null, 'the floor' => $this->floor === null, 'the walls' => $this->walls === null]));
    }

    /** @param Collection<int, Photo> $photos */
    public function done(Collection $photos): int
    {
        $missing = $this->missing($photos);

        return 100 - array_sum(array_intersect_key(['a photo' => 40, 'the size' => 30, 'the floor' => 15, 'the walls' => 15], array_flip($missing)));
    }
}
