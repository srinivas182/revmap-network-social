<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One role held by one person, alone or in an agency.
 *
 * @property int $id
 * @property int $user_id
 * @property Role $role
 * @property int|null $agency_id
 * @property string $status
 * @property list<string>|null $permissions
 * @property CarbonImmutable|null $licence_expires_on
 * @property CarbonImmutable|null $approved_at
 * @property int|null $office_id
 * @property string $pays agency or own
 * @property CarbonImmutable|null $leaves_on the last day
 * @property int|null $heir_id who takes over
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read Agency|null $agency
 * @property-read Collection<int, Check> $checks
 */
final class Membership extends Model
{
    protected $guarded = [];

    protected $attributes = ['agency_id' => null, 'permissions' => null, 'licence_expires_on' => null, 'approved_at' => null, 'office_id' => null, 'pays' => 'agency', 'leaves_on' => null, 'heir_id' => null];

    protected function casts(): array
    {
        return ['role' => Role::class, 'permissions' => 'array', 'licence_expires_on' => 'immutable_date', 'approved_at' => 'immutable_datetime', 'leaves_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return HasMany<Check, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(Check::class);
    }

    public function context(): RoleContext
    {
        return new RoleContext(
            (string) $this->id, $this->role, $this->status === 'active', $this->status,
            $this->agency_id, $this->agency?->name, $this->permissions, $this->pays === 'own', $this->status === 'active' || ($this->approved_at !== null && $this->status !== RoleContext::STOPPED),
        );
    }
}
