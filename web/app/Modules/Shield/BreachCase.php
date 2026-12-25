<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $title
 * @property CarbonImmutable $known_at
 * @property int|null $started_by
 * @property array<string, array{at: string, by: string, note: string|null}> $steps
 * @property bool $is_drill
 * @property CarbonImmutable|null $closed_at
 */
final class BreachCase extends Model
{
    protected $guarded = [];

    protected $attributes = ['steps' => '{}', 'is_drill' => false, 'closed_at' => null];

    protected function casts(): array
    {
        return ['steps' => 'array', 'is_drill' => 'boolean', 'known_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }
}
