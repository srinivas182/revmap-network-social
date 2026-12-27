<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message in a room.
 *
 * @property int $id
 * @property int $room_id
 * @property int|null $user_id
 * @property string $words
 * @property int|null $home_id
 * @property string $key
 * @property CarbonImmutable|null $removed_at
 * @property int|null $removed_by
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class Line extends Model
{
    public $timestamps = false;

    protected $table = 'room_messages';

    protected $guarded = [];

    protected $attributes = ['home_id' => null, 'removed_at' => null, 'removed_by' => null];

    protected function casts(): array
    {
        return ['words' => 'encrypted', 'removed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
