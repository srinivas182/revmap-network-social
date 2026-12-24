<?php

declare(strict_types=1);

namespace App\Platform\Events;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property array<string, mixed> $payload
 * @property Carbon $created_at
 */
final class RecordedEvent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'event_log';

    protected $fillable = ['name', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
