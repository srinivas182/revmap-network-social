<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tax invoice that SRE makes for a member, a payment note, or an adjustment of one. Written once.
 *
 * @property int $id
 * @property int $no
 * @property int $user_id
 * @property int $withdrawal_id
 * @property string $kind
 * @property int $gross
 * @property int $gst
 * @property int $held
 * @property int $net
 * @property array<string, mixed> $data
 * @property CarbonImmutable $at
 * @property-read Withdrawal $withdrawal
 */
final class TaxPaper extends Model
{
    public const KINDS = ['invoice' => 'Tax invoice', 'note' => 'Payment note', 'adjustment' => 'Adjustment note'];

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Withdrawal, $this> */
    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(Withdrawal::class);
    }

    public function number(): string
    {
        return 'SRE-R'.str_pad((string) $this->no, 6, '0', STR_PAD_LEFT);
    }
}
