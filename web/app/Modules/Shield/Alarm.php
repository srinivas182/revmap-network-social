<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $key
 * @property string $level high or medium
 * @property string $title
 * @property string $words
 * @property string $advice
 * @property string|null $address
 * @property int|null $user_id
 * @property string $state new, looking or closed
 * @property int|null $owner_id
 * @property string|null $note
 * @property bool $is_drill
 * @property CarbonImmutable $first_at
 * @property CarbonImmutable $last_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property-read User|null $owner
 */
final class Alarm extends Model
{
    protected $table = 'security_alerts';

    protected $guarded = [];

    protected $attributes = ['state' => 'new', 'address' => null, 'user_id' => null, 'owner_id' => null, 'note' => null, 'closed_at' => null, 'is_drill' => false];

    protected function casts(): array
    {
        return ['is_drill' => 'boolean', 'first_at' => 'immutable_datetime', 'last_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
