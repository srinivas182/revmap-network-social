<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Payments that go to the bank together. One person prepares it, and another agrees.
 *
 * @property int $id
 * @property string $request_id
 * @property string $status
 * @property int $people
 * @property int $cents
 * @property int $needs
 * @property int $prepared_by
 * @property int|null $agreed_by
 * @property int|null $agreed_too_by
 * @property string $way
 * @property int $files
 * @property CarbonImmutable|null $file_at
 * @property int|null $file_by
 * @property string|null $receipt
 * @property int|null $paid_by
 * @property string|null $outside_id
 * @property string|null $problem
 * @property string|null $reason
 * @property CarbonImmutable|null $agreed_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $done_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, Withdrawal> $withdrawals
 */
final class Batch extends Model
{
    public const LABELS = ['prepared' => 'Needs a yes', 'back' => 'Sent back', 'sending' => 'Going to the bank', 'sent' => 'At the bank', 'stuck' => 'Needs help', 'done' => 'Done'];

    protected $table = 'payout_batches';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['file_at' => 'immutable_datetime', 'agreed_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return HasMany<Withdrawal, $this> */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }

    public function number(): string
    {
        return 'P'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** It waits until a person paid it at the bank of SRE. */
    public function isAtDesk(): bool
    {
        return $this->way === 'bank' && $this->status === 'sent';
    }

    public function mayStop(): bool
    {
        return $this->status === 'stuck' || $this->isAtDesk();
    }

    public function label(): string
    {
        return $this->isAtDesk() ? 'Pay it at the bank' : self::LABELS[$this->status];
    }

    /** @return list<int> the people who already had a part in it */
    public function hands(): array
    {
        return array_values(array_filter([$this->prepared_by, $this->agreed_by, $this->agreed_too_by]));
    }
}
