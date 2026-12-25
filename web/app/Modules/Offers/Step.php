<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the record. The database refuses to change it.
 *
 * @property int $id
 * @property int $round_id
 * @property int|null $offer_id
 * @property int|null $by_id
 * @property string $who
 * @property string $kind
 * @property string $words
 * @property CarbonImmutable $at
 */
final class Step extends Model
{
    public const WHO = ['buyer' => 'Buyer', 'agent' => 'Agent', 'seller' => 'Seller', 'sre' => 'SRE', 'clock' => 'The clock'];

    public $timestamps = false;

    protected $table = 'offer_steps';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['at' => 'immutable_datetime'];
    }
}
