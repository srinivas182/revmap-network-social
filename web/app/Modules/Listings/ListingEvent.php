<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line in a listing's history.
 *
 * @property int $id
 * @property string $source person, crm or system
 * @property string $kind
 * @property array<string, array{0: mixed, 1: mixed}> $changes field => [before, after]
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class ListingEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
