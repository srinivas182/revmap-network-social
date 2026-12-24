<?php

declare(strict_types=1);

namespace App\Modules\Places\Contracts;

final readonly class Suburb
{
    public function __construct(public string $slug, public string $name, public string $state, public string $postcode, public float $lat, public float $lng) {}

    public function label(): string
    {
        return "{$this->name}, {$this->state} {$this->postcode}";
    }
}
