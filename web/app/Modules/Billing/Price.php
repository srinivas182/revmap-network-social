<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property CarbonImmutable $starts_on
 * @property list<array{upto?: int|null, postcode?: string|null, amount?: int, percent?: float}> $rows
 */
final class Price extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'product_prices';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'rows' => 'array'];
    }

    /**
     * The fee in cents for a home. The first row that reaches its price counts, and above the last row the last one does.
     *
     * @param  int  $value  the price or weekly rent, in dollars
     */
    public function forHome(int $value): ?int
    {
        $row = null;

        foreach ($this->rows as $row) {
            if (($row['upto'] ?? null) === null || $value <= $row['upto']) {
                break;
            }
        }

        return $row === null ? null : (int) ($row['amount'] ?? round($value * (float) ($row['percent'] ?? 0)));
    }

    /** A row for this postcode wins over the row for all. */
    public function forPostcode(?string $postcode = null): ?int
    {
        $rows = collect($this->rows);

        return $rows->first(fn (array $row): bool => $postcode !== null && ($row['postcode'] ?? null) === $postcode)['amount'] ?? $rows->first(fn (array $row): bool => ($row['postcode'] ?? null) === null)['amount'] ?? null;
    }
}
