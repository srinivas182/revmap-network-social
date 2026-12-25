<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $user_id
 * @property list<int> $ideas
 * @property bool $is_private
 * @property string|null $path
 * @property int $size
 * @property int $opened
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $gone_at
 * @property-read User|null $user
 */
final class Pack extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'idea_packs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ideas' => 'array', 'is_private' => 'boolean', 'created_at' => 'immutable_datetime', 'gone_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
