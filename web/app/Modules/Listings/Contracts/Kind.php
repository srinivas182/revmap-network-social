<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

enum Kind: string
{
    case Residential = 'residential';
    case Land = 'land';
    case Rural = 'rural';
    case Commercial = 'commercial';
    case Business = 'business';
    case Holiday = 'holiday';

    public function label(): string
    {
        return $this === self::Holiday ? 'Holiday rental' : ucfirst($this->value);
    }

    /** @return list<string> the types agents already know from their CRM */
    public function categories(): array
    {
        return match ($this) {
            self::Residential, self::Holiday => ['House', 'Unit', 'Apartment', 'Townhouse', 'Villa', 'Duplex', 'Terrace', 'Studio', 'Flat', 'Acreage', 'Block of units', 'Retirement', 'Serviced apartment', 'Warehouse conversion', 'Other'],
            self::Land => ['Residential land', 'Commercial land', 'Other'],
            self::Rural => ['Lifestyle', 'Farmlet', 'Mixed farming', 'Cropping', 'Dairy', 'Horticulture', 'Livestock', 'Viticulture', 'Other'],
            self::Commercial => ['Offices', 'Retail', 'Industrial / Warehouse', 'Showrooms / Bulky goods', 'Land / Development', 'Hotel / Leisure', 'Medical / Consulting', 'Commercial farming', 'Other'],
            self::Business => ['Food and hospitality', 'Retail', 'Services', 'Industrial', 'Leisure', 'Rural', 'Franchise', 'Other'],
        };
    }

    public function hasRooms(): bool
    {
        return $this === self::Residential || $this === self::Holiday;
    }
}
