<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who manages or supports a group.
 *
 * @property int $id
 * @property int $group_id
 * @property int|null $user_id
 * @property string $role
 * @property string $status
 * @property string|null $email
 * @property string|null $token
 * @property int|null $invited_by
 * @property bool $is_shown
 * @property bool $is_first
 * @property CarbonImmutable|null $since
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 * @property-read Group $group
 */
final class Person extends Model
{
    protected $table = 'group_people';

    protected $guarded = [];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['is_shown' => 'boolean', 'is_first' => 'boolean', 'since' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
