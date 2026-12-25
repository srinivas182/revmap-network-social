<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $topic
 * @property string $code
 * @property string $words
 * @property int|null $by
 * @property CarbonImmutable $at
 * @property string $before
 * @property string $mark
 * @property-read Collection<int, Line> $lines
 */
final class Posting extends Model
{
    public const CODES = ['in' => 'Money came in', 'ready' => 'Reward ready', 'check' => 'Held for a check', 'back' => 'Customer got money back', 'divided' => 'Divided', 'kept' => 'Stays with SRE', 'cancelled' => 'Cancelled', 'correction' => 'Correction', 'first' => 'Brought into the books', 'paid' => 'Paid out', 'out' => 'On its way to the bank', 'returned' => 'Came back to the wallet'];

    public $timestamps = false;

    protected $table = 'ledger_postings';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['at' => 'immutable_datetime'];
    }

    /** @return HasMany<Line, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(Line::class)->orderBy('id');
    }

    public function number(): string
    {
        return 'L-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
