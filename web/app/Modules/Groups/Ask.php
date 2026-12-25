<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something one manager asks and another decides.
 *
 * @property int $id
 * @property int $group_id
 * @property string $kind
 * @property string $words
 * @property array<string, mixed> $data
 * @property string $status
 * @property int $asked_by
 * @property int|null $decided_by
 * @property string|null $reason
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 */
final class Ask extends Model
{
    protected $table = 'group_requests';

    protected $guarded = [];

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
