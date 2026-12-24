<?php

declare(strict_types=1);

namespace App\Modules\Health;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Status $status
 * @property list<array{name: string, status: string, message: string}> $checks
 * @property Carbon $created_at
 */
final class HealthSample extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => Status::class, 'checks' => 'array'];
    }
}
