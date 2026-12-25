<?php

declare(strict_types=1);

namespace App\Modules\Market;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One home that sold.
 *
 * @property int $id
 * @property int|null $file_id
 * @property int|null $listing_id
 * @property string|null $same
 * @property string $address
 * @property string $suburb
 * @property string $state
 * @property string $postcode
 * @property string $kind
 * @property int $price
 * @property CarbonImmutable $sold_on
 * @property int|null $land
 * @property int|null $beds
 * @property int|null $baths
 * @property int|null $cars
 * @property-read Load|null $file
 */
final class Sale extends Model
{
    public const KINDS = ['house' => 'House', 'unit' => 'Unit or townhouse', 'land' => 'Land'];

    public $timestamps = false;

    protected $table = 'market_sales';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sold_on' => 'immutable_date', 'hidden_at' => 'immutable_datetime', 'price' => 'integer', 'land' => 'integer'];
    }

    /** @return BelongsTo<Load, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(Load::class, 'file_id');
    }

    public static function kindOf(string $kind, string $category): ?string
    {
        return match (true) {
            $kind === 'land' => $category === 'Commercial land' ? null : 'land',
            $kind !== 'residential' || $category === 'Block of units' => null,
            in_array($category, ['House', 'Terrace', 'Acreage', 'Warehouse conversion', 'Other'], true) => 'house',
            default => 'unit',
        };
    }

    /** The same mark for one sale that came from two places. Street words are written in many ways, so only the first word counts. */
    public static function mark(?string $unit, ?string $number, ?string $street, string $postcode, int $price): ?string
    {
        $plain = fn (?string $text): string => (string) preg_replace('/[^a-z0-9]/', '', Str::lower((string) $text));

        return blank($number) || blank($street) ? null : mb_substr("{$plain($unit)}/{$plain($number)}/{$plain(explode(' ', trim($street))[0])}/{$postcode}/{$price}", 0, 120);
    }
}
