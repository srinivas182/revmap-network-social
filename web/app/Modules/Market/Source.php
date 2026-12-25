<?php

declare(strict_types=1);

namespace App\Modules\Market;

/** Files that SRE may use. The publisher is named beside every figure that comes from it. */
enum Source: string
{
    case VicHouses = 'vic-houses';
    case VicUnits = 'vic-units';
    case VicLand = 'vic-land';
    case VicRentHouses = 'vic-rent-houses';
    case VicRentUnits = 'vic-rent-units';
    case NswSales = 'nsw-sales';
    case OtherMiddles = 'other-middles';
    case OtherSales = 'other-sales';

    /** @return array{label: string, what: string, kind: string|null, state: string|null, publisher: string|null, licence: string|null, link: string|null, help: string} */
    public function about(): array
    {
        $vic = ['what' => 'middles', 'state' => 'VIC', 'publisher' => 'Valuer-General Victoria', 'licence' => 'Creative Commons Attribution 4.0', 'link' => 'https://www.land.vic.gov.au/valuations/resources-and-reports/property-sales-statistics', 'help' => 'Open the sheet in Excel and save it as CSV. New each quarter.'];
        $rent = ['what' => 'middles', 'state' => 'VIC', 'publisher' => 'Homes Victoria, Rental Report', 'licence' => 'Creative Commons Attribution 4.0', 'link' => 'https://www.dffh.vic.gov.au/publications/rental-report', 'help' => 'Open the sheet in Excel and save it as CSV. New each quarter.'];
        $own = ['state' => null, 'publisher' => null, 'licence' => null, 'link' => null];

        return match ($this) {
            self::VicHouses => ['label' => 'Victoria: houses, middle prices', 'kind' => 'house', ...$vic], self::VicUnits => ['label' => 'Victoria: units, middle prices', 'kind' => 'unit', ...$vic], self::VicLand => ['label' => 'Victoria: vacant land, middle prices', 'kind' => 'land', ...$vic],
            self::VicRentHouses => ['label' => 'Victoria: houses, middle rents', 'kind' => 'rent-house', ...$rent], self::VicRentUnits => ['label' => 'Victoria: units, middle rents', 'kind' => 'rent-unit', ...$rent],
            self::NswSales => ['label' => 'New South Wales: every sale', 'what' => 'sales', 'kind' => null, 'state' => 'NSW', 'publisher' => 'Valuer General NSW', 'licence' => 'Creative Commons Attribution', 'link' => 'https://valuation.property.nsw.gov.au/embed/propertySalesInformation', 'help' => 'The zip or .DAT file, as it is. New each week.'],
            self::OtherMiddles => ['label' => 'Another list of middle prices', 'what' => 'middles', 'kind' => null, 'help' => 'CSV with a suburb and a column for each year or quarter.', ...$own],
            self::OtherSales => ['label' => 'Another list of sales', 'what' => 'sales', 'kind' => null, 'help' => 'CSV with address, suburb, postcode, price, date, type, beds, baths, cars and land.', ...$own],
        };
    }
}
