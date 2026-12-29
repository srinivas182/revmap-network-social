<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What a buyer offered at one moment. Never changed; a better offer is a new one.
 *
 * @property int $id
 * @property int $offer_id
 * @property int $price
 * @property int $deposit
 * @property int|null $deposit_cents a deposit in dollars; empty means the percentage counts
 * @property int $settle_days
 * @property list<string> $conditions
 * @property string|null $words
 * @property CarbonImmutable $at
 */
final class Version extends Model
{
    public $timestamps = false;

    protected $table = 'offer_versions';

    protected $guarded = [];

    protected $attributes = ['words' => null, 'deposit_cents' => null];

    protected function casts(): array
    {
        return ['price' => 'integer', 'deposit_cents' => 'integer', 'conditions' => 'array', 'at' => 'immutable_datetime'];
    }

    /** @return array{price: int, deposit: int, depositCents: int, isFixed: bool, days: int, conditions: list<string>, words: string|null, at: string} */
    public function toView(): array
    {
        return ['price' => $this->price, 'deposit' => $this->deposit, 'depositCents' => $this->deposit_cents ?? intdiv($this->price * $this->deposit, 100), 'isFixed' => $this->deposit_cents !== null, 'days' => $this->settle_days, 'conditions' => $this->conditions, 'words' => $this->words, 'at' => $this->at->toIso8601String()];
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    public function inWords(): string
    {
        $on = array_map(fn (string $one): string => Str::lower(Round::CONDITIONS[$one] ?? $one), $this->conditions);

        return self::money($this->price).', '.($this->deposit_cents === null ? "{$this->deposit}%" : self::money($this->deposit_cents))." deposit, settles in {$this->settle_days} days, ".($on === [] ? 'no conditions' : 'only if: '.implode(', ', $on));
    }
}
