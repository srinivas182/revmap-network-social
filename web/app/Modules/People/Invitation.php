<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $agency_id
 * @property string $email
 * @property Role $role
 * @property list<string> $permissions
 * @property string $token_hash
 * @property int $invited_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $office_id
 * @property string $pays
 * @property-read Agency $agency
 */
final class Invitation extends Model
{
    protected $guarded = [];

    protected $attributes = ['accepted_at' => null, 'ended_at' => null, 'office_id' => null, 'pays' => 'agency'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'permissions' => 'array', 'expires_at' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->ended_at === null && $this->expires_at->isFuture();
    }

    public static function findOpen(string $token): ?self
    {
        $invitation = self::query()->with('agency')->where('token_hash', hash('sha256', $token))->first();

        return $invitation?->isOpen() ? $invitation : null;
    }
}
