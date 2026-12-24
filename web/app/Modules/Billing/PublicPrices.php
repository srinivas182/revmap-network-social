<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\Till;

/** What anyone may read about our prices. The price page and the assistant use the same words. */
final readonly class PublicPrices
{
    public function __construct(private Till $till) {}

    /** @return list<array{id: int, name: string, summary: string|null, points: list<string>, words: string, rental: bool, credits: int, now: int, full: int}> cents, for a home with this price and rent */
    public function packages(int $price, int $rent): array
    {
        return array_values(array_filter(array_map(function (array $one) use ($price, $rent): ?array {
            $rule = Rule::from($one['rule']);
            $fee = $rule->campaign === null || ! $rule->fits($rule->campaign->isRental(), 'residential') ? null : $this->till->price($one['id'], $rule->campaign->isRental() ? $rent : $price);

            return $fee === null ? null : ['id' => $one['id'], 'name' => $one['name'], 'summary' => $one['summary'], 'points' => $one['points'], 'words' => $one['words'], 'rental' => $rule->campaign->isRental(), 'credits' => $rule->credits, 'now' => $rule->first($fee), 'full' => $rule->full($fee)];
        }, $this->till->shelf('listing'))));
    }

    /** @return list<array{name: string, days: int, price: int|null}> */
    public function spots(string $postcode): array
    {
        return array_map(fn (array $one): array => ['name' => $one['name'], 'days' => (int) $one['rule']['days'], 'price' => $this->till->price($one['id'], postcode: $postcode)], $this->till->shelf('advert'));
    }

    /** @return list<array{name: string, price: int|null}> */
    public function packs(): array
    {
        return array_map(fn (array $one): array => ['name' => $one['name'], 'price' => $one['from']], $this->till->shelf('credits'));
    }
}
