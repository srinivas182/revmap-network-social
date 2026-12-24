<?php

declare(strict_types=1);

namespace App\Platform\Api;

/** What the app gets from one page. An app on a phone may be a year old, so a shape only ever gains fields. */
interface Shape
{
    /**
     * @param  array<string, mixed>  $page  what the website's page gets
     * @return array<string, mixed>
     */
    public function of(array $page): array;
}
