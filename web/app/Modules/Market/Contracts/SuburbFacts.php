<?php

declare(strict_types=1);

namespace App\Modules\Market\Contracts;

interface SuburbFacts
{
    /**
     * Prices and rents of a suburb with their source, or null when there are none to show.
     *
     * @return array{lines: list<array<string, mixed>>, sold: list<array<string, mixed>>}|null
     */
    public function of(string $slug): ?array;
}
