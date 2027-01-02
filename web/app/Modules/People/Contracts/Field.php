<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** What kind of property somebody works with. They say it when they join, and can change it in their profile. */
enum Field: string
{
    case Residential = 'residential';
    case Commercial = 'commercial';
    case Rural = 'rural';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $one): array => ['value' => $one->value, 'label' => $one->label()], self::cases());
    }
}
