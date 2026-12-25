<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What happened with one home in one week.
 *
 * @property int $id
 * @property int $listing_id
 * @property CarbonImmutable $week
 * @property array<string, int> $numbers
 * @property list<string> $advice
 * @property string|null $note
 * @property int $sent
 */
final class Report extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'seller_reports';

    protected $guarded = [];

    protected $attributes = ['note' => null, 'sent' => 0];

    protected function casts(): array
    {
        return ['week' => 'immutable_date', 'numbers' => 'array', 'advice' => 'array', 'sent' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
