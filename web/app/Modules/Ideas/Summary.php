<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $user_id
 * @property int $every
 * @property CarbonImmutable|null $sent_at
 * @property-read User $user
 */
final class Summary extends Model
{
    public const EVERY = [1 => 'Every day', 2 => 'Every second day', 7 => 'Every week'];

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'idea_summaries';

    protected $primaryKey = 'user_id';

    protected $guarded = [];

    protected $attributes = ['sent_at' => null];

    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime', 'every' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDue(): bool
    {
        // An hour less, so a clock that runs a little late never skips a day.
        return $this->sent_at === null || $this->sent_at->addDays($this->every)->subHour()->isPast();
    }
}
