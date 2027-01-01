<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Billing\Contracts\Till;
use App\Modules\Listings\Contracts\HomeCounts;
use App\Modules\Stays\Contracts\StayCounts;

/** Where an advert reaches the most people: homes on the site now, a free place and the price. */
final readonly class Where
{
    public function __construct(private HomeCounts $homes, private StayCounts $stays, private Till $till) {}

    /**
     * @param  list<string>|null  $only  just these postcodes
     * @param  list<string>  $not
     * @return list<array{postcode: string, suburb: string, homes: int, spot: int, label: string, price: int, sharing: int}> the most homes first
     */
    public function best(int $most, ?array $only = null, array $not = [], bool $forStays = false): array
    {
        $all = $forStays ? $this->stays->byPostcode() : $this->homes->byPostcode();
        $counts = array_diff_key($only === null ? $all : array_intersect_key($all, array_flip($only)), array_flip($not));
        uasort($counts, fn (array $a, array $b): int => $b['homes'] <=> $a['homes']);
        $shelf = array_filter($this->till->shelf('advert'), fn (array $one): bool => in_array((int) $one['rule']['spot'], Spot::values($forStays), true));
        $found = [];

        foreach ($counts as $code => $one) {
            $best = null;

            foreach ($shelf as $offer) {
                $spot = Spot::from((int) $offer['rule']['spot']);
                $price = $this->till->price((int) $offer['id'], postcode: (string) $code);

                if ($price === null) {
                    continue;
                }

                $room = Room::first((string) $code, $spot, (int) $offer['rule']['days']);

                // The place with the fewest others, then the cheapest.
                if ($room['from']->lte(today()->addDays(7)) && ($best === null || [$room['sharing'], $price] < [$best['sharing'], $best['price']])) {
                    $best = ['spot' => $spot->value, 'label' => $spot->label(), 'price' => $price, 'sharing' => $room['sharing']];
                }
            }

            $best !== null && $found[] = ['postcode' => (string) $code, 'suburb' => $one['suburb'], 'homes' => $one['homes'], ...$best];

            if (count($found) >= $most) {
                break;
            }
        }

        return $found;
    }
}
