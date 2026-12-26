<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What someone wrote under a task.
 *
 * @property int $id
 * @property int $task_id
 * @property int|null $user_id
 * @property string $words
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class Note extends Model
{
    public $timestamps = false;

    protected $table = 'task_notes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
