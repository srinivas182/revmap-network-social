<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property Kind $kind
 * @property string $name
 * @property string|null $summary
 * @property list<string> $points
 * @property array<string, mixed> $rule
 * @property int $position
 * @property bool $is_on
 * @property-read Collection<int, Price> $prices
 */
final class Product extends Model
{
    protected $guarded = [];

    protected $attributes = ['points' => '[]', 'rule' => '{}', 'position' => 10, 'is_on' => false, 'summary' => null];

    protected function casts(): array
    {
        return ['kind' => Kind::class, 'points' => 'array', 'rule' => 'array', 'is_on' => 'boolean'];
    }

    /** @return HasMany<Price, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class)->orderByDesc('starts_on')->orderByDesc('id');
    }

    /** A rental, a Basic package and a package for sellers are paid once, whatever the package said before. Homes that are paid already go on with their own rule. */
    public function rules(): Rule
    {
        $campaign = Campaign::tryFrom((string) ($this->rule['campaign'] ?? ''));
        $isOnce = $campaign !== null && ($campaign->isRental() || $campaign->isPlain() || ($this->rule['for'] ?? null) === 'seller');

        return Rule::from($isOnce ? [...$this->rule, 'first' => 100] : $this->rule);
    }

    /** As a seller buys it, also when it is for agents too: the whole fee at the start (Wes, 2 January 2027). Only to look at, never to save. */
    public function forSeller(): self
    {
        $copy = clone $this;
        $copy->rule = [...$this->rule, 'first' => 100];

        return $copy;
    }

    public function price(?CarbonImmutable $on = null): ?Price
    {
        return $this->prices->first(fn (Price $one): bool => $one->starts_on->lte($on ?? self::today()));
    }

    /** A higher price that is planned already, so people read what the usual price is. */
    public function rises(): ?Price
    {
        $now = $this->price()?->forPostcode();

        return $now === null ? null : $this->prices->reverse()->first(fn (Price $one): bool => $one->starts_on->gt(self::today()) && (int) $one->forPostcode() > $now);
    }

    /** A day in Australia, where the prices apply. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now('Australia/Melbourne')->toDateString());
    }
}
