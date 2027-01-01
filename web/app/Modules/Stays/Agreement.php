<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Who agreed to which words, and when. It is never changed.
 *
 * @property int $id
 * @property int $stay_id
 * @property int $user_id
 * @property string $name
 * @property int $version
 * @property list<string> $points
 * @property CarbonImmutable $created_at
 */
final class Agreement extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'stay_agreements';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['points' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
