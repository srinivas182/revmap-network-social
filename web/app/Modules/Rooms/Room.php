<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * @property int $id
 * @property int $group_id
 * @property bool $is_open
 * @property int|null $opened_by
 * @property bool $only_managers
 * @property int|null $pinned_id
 * @property int $last_id
 * @property CarbonImmutable|null $shut_at
 * @property CarbonImmutable $created_at
 */
final class Room extends Model
{
    protected $guarded = [];

    protected $attributes = ['is_open' => true, 'only_managers' => false, 'pinned_id' => null, 'last_id' => 0, 'shut_at' => null];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'only_managers' => 'boolean', 'shut_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function isLive(): bool
    {
        return $this->is_open && $this->shut_at === null;
    }

    public function person(int $userId): ?stdClass
    {
        return DB::table('room_people')->where(['room_id' => $this->id, 'user_id' => $userId])->first();
    }

    /** @return list<int> who is in the room now */
    public function inside(): array
    {
        return array_values(DB::table('room_people')->where('room_id', $this->id)->whereNull('removed_at')->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /** @param array<string, mixed> $to */
    public function put(int $userId, array $to): void
    {
        DB::table('room_people')->where(['room_id' => $this->id, 'user_id' => $userId])->update($to);
    }
}
