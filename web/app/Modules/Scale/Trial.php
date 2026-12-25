<?php

declare(strict_types=1);

namespace App\Modules\Scale;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One load test or drill that was really done.
 *
 * @property int $id
 * @property Kind $kind
 * @property string $place
 * @property int|null $homes
 * @property int|null $people
 * @property bool $ok
 * @property list<array{name: string, first: float, usual: float, target: float, unit: string, note: string, ok: bool}> $results
 * @property CarbonImmutable $done_at
 */
final class Trial extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'scale_trials';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => Kind::class, 'ok' => 'boolean', 'results' => 'array', 'done_at' => 'immutable_datetime'];
    }
}
