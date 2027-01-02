<?php

declare(strict_types=1);

namespace App\Modules\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Everything that is in a home, under its Property Card.
 *
 * @property int $id
 * @property int $card_id
 * @property int $user_id
 * @property string $plan
 * @property int|null $price_from
 * @property int|null $price_to
 * @property int|null $house_m2
 * @property string|null $garden
 * @property string|null $hot_water
 * @property int|null $hot_water_count
 * @property string|null $solar
 * @property string|null $electricity
 * @property string|null $gas
 * @property list<string> $features
 * @property int|null $agent_id whom the owner calls their agent
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, Room> $rooms
 * @property-read Collection<int, Photo> $photos
 * @property-read Collection<int, Thing> $things
 * @property-read Collection<int, Helper> $helpers
 */
final class Record extends Model
{
    public const ABOUT = ['plan', 'price_from', 'price_to', 'house_m2', 'garden', 'hot_water', 'hot_water_count', 'solar', 'electricity', 'gas', 'features'];

    protected $table = 'home_records';

    protected $guarded = [];

    protected $attributes = ['plan' => 'keep', 'features' => '[]'];

    protected function casts(): array
    {
        return ['features' => 'array', 'price_from' => 'integer', 'price_to' => 'integer', 'house_m2' => 'integer', 'hot_water_count' => 'integer', 'reviewed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public const MOST_ROOMS = 60;

    /** One more room at the end, or null when the home is full. A second one of a kind gets a number. */
    public function addRoom(string $kind, ?string $name = null): ?Room
    {
        if ($this->rooms->count() >= self::MOST_ROOMS || $kind === '') {
            return null;
        }

        $same = $this->rooms->where('kind', $kind)->count();
        $room = $this->rooms()->create(['kind' => mb_substr($kind, 0, 30), 'name' => $name ?? ($same === 0 ? null : mb_substr($kind.' '.($same + 1), 0, 40)), 'position' => (int) $this->rooms->max('position') + 1]);
        $this->rooms->push($room);

        return $room;
    }

    /** @param list<int> $ids as they stand on the page, the first one first */
    public function orderPhotos(array $ids): void
    {
        foreach ($ids as $at => $id) {
            $this->photos()->whereKey($id)->update(['position' => $at + 1]);
        }
    }

    /** @return HasMany<Room, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Photo, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Thing, $this> */
    public function things(): HasMany
    {
        return $this->hasMany(Thing::class)->orderBy('id');
    }

    /** @return HasMany<Helper, $this> */
    public function helpers(): HasMany
    {
        return $this->hasMany(Helper::class)->orderByDesc('id');
    }

    public function isOld(): bool
    {
        return ($this->reviewed_at ?? $this->created_at)->lt(now()->subYear());
    }

    public function folder(): string
    {
        return self::folderOf($this->user_id)."/{$this->card_id}";
    }

    public static function folderOf(int $userId): string
    {
        return "home-records/{$userId}";
    }

    /** From 0 to 100: the middle of all rooms. */
    public function done(): int
    {
        return $this->rooms->isEmpty() ? 0 : (int) round((float) $this->rooms->avg(fn (Room $one): int => $one->done($this->photos)));
    }
}
