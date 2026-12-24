<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Models\User;
use App\Platform\Roles\StaffArea;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $action
 * @property StaffArea $area
 * @property array<string, mixed> $data
 * @property string $title
 * @property string $detail
 * @property string $reason
 * @property int $asked_by
 * @property string $status
 * @property int|null $decided_by
 * @property string|null $answer
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 * @property-read User $asker
 */
final class Change extends Model
{
    protected $table = 'sensitive_changes';

    protected $guarded = [];

    protected $attributes = ['status' => 'waiting', 'decided_by' => null, 'answer' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['data' => 'array', 'area' => StaffArea::class, 'created_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }
}
