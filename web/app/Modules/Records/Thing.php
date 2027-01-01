<?php

declare(strict_types=1);

namespace App\Modules\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 * @property bool $is_new from a helper, and the owner has not decided
 * @property-read string|null $by who added it, when it was not the owner
 * @property-read Helper|null $helper
 */
final class Thing extends Model
{
    protected $table = 'record_things';

    protected $guarded = [];

    protected $attributes = ['stays' => true, 'is_new' => false];

    protected function casts(): array
    {
        return ['serial' => 'encrypted', 'paid' => 'encrypted', 'bought_on' => 'immutable_date', 'warranty_until' => 'immutable_date', 'stays' => 'boolean', 'is_new' => 'boolean', 'spot_x' => 'integer', 'spot_y' => 'integer'];
    }

    /** @return BelongsTo<Helper, $this> */
    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class);
    }

    protected function getByAttribute(): ?string
    {
        return $this->helper_id === null ? null : $this->helper?->name;
    }

    /** @return array<string, mixed> */
    public function view(): array
    {
        return ['id' => $this->id, 'by' => $this->by, 'isNew' => $this->is_new, 'room' => $this->room_id, ...$this->only(['name', 'brand', 'model', 'power', 'serial', 'paid', 'stays', 'notes', 'photo_id', 'spot_x', 'spot_y', 'label_id', 'receipt_id']), 'bought_on' => $this->bought_on?->format('Y-m'), 'warranty_until' => $this->warranty_until?->format('Y-m')];
    }
}
