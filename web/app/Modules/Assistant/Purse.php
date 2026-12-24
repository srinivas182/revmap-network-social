<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property string $month
 * @property int $free
 * @property int $extra
 * @property CarbonImmutable|null $asked_at
 */
final class Purse extends Model
{
    protected $table = 'ai_purses';

    protected $guarded = [];

    protected $attributes = ['agency_id' => null, 'user_id' => null, 'extra' => 0, 'asked_at' => null];

    protected function casts(): array
    {
        return ['asked_at' => 'immutable_datetime'];
    }

    public function left(): int
    {
        return $this->free + $this->extra;
    }
}
