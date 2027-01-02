<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property CarbonImmutable $starts_on
 * @property int|null $user_id who typed it; null for a sample
 * @property list<array{upto?: int|null, postcode?: string|null, amount?: int, list?: float, social?: float, less?: int}> $rows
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
     * A row is a fee in dollars, or two percentages: the listing fee and the social marketing bonus. Basic follows the normal package: so many percent less.
     *
     * @param  int  $value  the price or weekly rent, in dollars
     * @param  CarbonImmutable|null  $on  the normal package as it was that day; today when nothing is said
     */
    public function forHome(int $value, ?Campaign $campaign, ?CarbonImmutable $on = null): ?int
    {
        if (isset($this->rows[0]['less'])) {
            $normal = $this->normal($on)?->forHome($value, Campaign::NORMAL);

            return $normal === null ? null : (int) round($normal * (100 - $this->rows[0]['less']) / 10_000) * 100;
        }

        $row = null;

        foreach ($this->rows as $row) {
            if ($value <= ($row['upto'] ?? PHP_INT_MAX)) {
                break;
            }
        }

        if ($row === null) {
            return null;
        }

        // By the day, the percentage is of the home's own price. Otherwise it is of the row's amount.
        $base = $campaign?->byDay() ? $value : ($row['upto'] ?? $value);

        return $row['amount'] ?? (int) round($base * ((float) ($row['list'] ?? 0) + (float) ($row['social'] ?? 0)));
    }

    /** The price of the normal package for the same people and the same kind of home, which a Basic package follows. */
    public function normal(?CarbonImmutable $on = null): ?Price
    {
        return once(function () use ($on): ?Price {
            $rule = Product::query()->findOrFail($this->product_id)->rules();
            $products = Product::query()->with('prices')->where(['kind' => Kind::Listing->value, 'is_on' => true])->get();

            return PublishController::pick($products, Campaign::NORMAL, false, $rule->kinds[0] ?? 'residential', $rule->for ?? 'agent')?->price($on);
        });
    }

    /** The part of the fee that is for people who share, in hundredths of a percent. Null when the row is one amount. */
    public function social(int $value): ?int
    {
        $row = collect($this->rows)->first(fn (array $row): bool => $value <= ($row['upto'] ?? PHP_INT_MAX)) ?? collect($this->rows)->last();
        $sum = (float) ($row['list'] ?? 0) + (float) ($row['social'] ?? 0);

        return $sum > 0 ? (int) round((float) ($row['social'] ?? 0) / $sum * 10000) : null;
    }

    /** A row for this postcode wins over the row for all. */
    public function forPostcode(?string $postcode = null): ?int
    {
        $rows = collect($this->rows);

        return $rows->first(fn (array $row): bool => $postcode !== null && ($row['postcode'] ?? null) === $postcode)['amount'] ?? $rows->first(fn (array $row): bool => ($row['postcode'] ?? null) === null)['amount'] ?? null;
    }
}
