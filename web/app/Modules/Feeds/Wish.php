<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property Crm $crm
 * @property CarbonImmutable|null $told_at
 * @property-read User $user
 */
final class Wish extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'feed_wishes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['crm' => Crm::class, 'told_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
