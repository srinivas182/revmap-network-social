<?php

declare(strict_types=1);

namespace App\Modules\Regions;

use App\Platform\Regions\Area;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $state
 * @property list<string> $postcodes
 * @property array{agencies: int, homes: int, buyers: int, adverts: int} $goals
 * @property array<string, array{at: string, by: int}> $ticks
 * @property CarbonImmutable|null $opens_on
 * @property CarbonImmutable|null $opened_at
 */
final class Region extends Model
{
    protected $guarded = [];

    protected $attributes = ['ticks' => '{}', 'opens_on' => null, 'opened_at' => null];

    protected function casts(): array
    {
        return ['postcodes' => 'array', 'goals' => 'array', 'ticks' => 'array', 'opens_on' => 'immutable_date', 'opened_at' => 'immutable_datetime'];
    }

    public function area(): Area
    {
        return new Area($this->name, $this->state, $this->postcodes, $this->goals);
    }
}
