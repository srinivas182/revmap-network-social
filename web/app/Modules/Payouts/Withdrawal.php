<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time that a member moves money to their bank.
 *
 * @property int $id
 * @property int $user_id
 * @property string $request_id
 * @property string $status
 * @property int $gross
 * @property int $gst
 * @property bool $gst_on_top
 * @property int $held
 * @property int $net
 * @property string $paper
 * @property array{name: string, bsb: string, number: string, legal: string, kind: string, abn: string|null, gst: bool, statement: string|null, address: array{street: string, suburb: string, state: string, postcode: string}, stripe?: string|null} $to
 * @property string $bank_mark
 * @property CarbonImmutable $from_at
 * @property int|null $batch_id
 * @property string $way
 * @property string|null $payout_id
 * @property int $tries
 * @property string|null $transfer_id
 * @property string|null $reason
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $returned_at
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 * @property-read Batch|null $batch
 */
final class Withdrawal extends Model
{
    /** Still on its way, so the money is neither in the wallet nor in the bank. */
    public const OPEN = ['asked', 'prepared', 'sending', 'sent'];

    protected $guarded = [];

    protected $hidden = ['to'];

    protected function casts(): array
    {
        return ['to' => 'encrypted:array', 'gst_on_top' => 'boolean', 'from_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime', 'returned_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function number(): string
    {
        return 'W'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** The words a member reads. */
    public function label(): string
    {
        return match ($this->status) {
            'asked' => 'Waits for payment', 'prepared' => 'Being checked', 'sending', 'sent' => 'On its way to your bank', 'paid' => 'In your bank', 'cancelled' => 'Cancelled', default => 'Came back to your wallet',
        };
    }
}
