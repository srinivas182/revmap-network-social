<?php

declare(strict_types=1);

namespace App\Modules\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An appliance or a fitting.
 *
 * @property int $id
 * @property int $record_id
 * @property int|null $room_id
 * @property string $name
 * @property string|null $brand
 * @property string|null $model
 * @property string|null $power
 * @property string|null $serial
 * @property string|null $paid in dollars
 * @property CarbonImmutable|null $bought_on
 * @property CarbonImmutable|null $warranty_until
 * @property bool $stays
 * @property string|null $notes
 * @property int|null $photo_id
 * @property int|null $spot_x
 * @property int|null $spot_y
 * @property int|null $label_id
 * @property int|null $receipt_id
 * @property int|null $helper_id
 */
final class Thing extends Model
{
    protected $table = 'record_things';

    protected $guarded = [];

    protected $attributes = ['stays' => true];

    protected function casts(): array
    {
        return ['serial' => 'encrypted', 'paid' => 'encrypted', 'bought_on' => 'immutable_date', 'warranty_until' => 'immutable_date', 'stays' => 'boolean', 'spot_x' => 'integer', 'spot_y' => 'integer'];
    }

    /** @return array<string, mixed> */
    public function view(): array
    {
        return ['id' => $this->id, 'room' => $this->room_id, ...$this->only(['name', 'brand', 'model', 'power', 'serial', 'paid', 'stays', 'notes', 'photo_id', 'spot_x', 'spot_y', 'label_id', 'receipt_id']), 'bought_on' => $this->bought_on?->format('Y-m'), 'warranty_until' => $this->warranty_until?->format('Y-m')];
    }
}
