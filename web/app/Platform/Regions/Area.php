<?php

declare(strict_types=1);

namespace App\Platform\Regions;

/** A part of the country that opens as one: its postcodes and what it should reach first. */
final readonly class Area
{
    /**
     * @param  list<string>  $postcodes
     * @param  array{agencies: int, homes: int, buyers: int, adverts: int}  $goals
     */
    public function __construct(public string $name, public string $state, public array $postcodes, public array $goals) {}
}
