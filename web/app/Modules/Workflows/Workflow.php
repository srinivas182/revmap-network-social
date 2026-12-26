<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * "When this happens, do that", in the words of one person.
 *
 * @property int $id
 * @property int $user_id
 * @property Role $role
 * @property int|null $agency_id
 * @property string $name
 * @property string $trigger
 * @property bool $is_team
 * @property list<array<string, mixed>> $checks
 * @property list<array<string, mixed>> $steps
 * @property array{at: string, days?: list<int>, day?: int}|null $clock
 * @property bool $is_on
 * @property string|null $why_off
 * @property CarbonImmutable|null $turned_on_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 */
final class Workflow extends Model
{
    protected $guarded = [];

    protected $attributes = ['agency_id' => null, 'is_team' => false, 'checks' => '[]', 'steps' => '[]', 'clock' => null, 'is_on' => false, 'why_off' => null, 'turned_on_at' => null];

    protected function casts(): array
    {
        return ['role' => Role::class, 'is_team' => 'boolean', 'checks' => 'array', 'steps' => 'array', 'clock' => 'array', 'is_on' => 'boolean', 'turned_on_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Run, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }
}
