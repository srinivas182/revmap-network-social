<?php

declare(strict_types=1);

namespace App\Modules\Boosts\Contracts;

/** What a raise of the bonus costs, before there is a listing. */
interface BoostPrice
{
    /** @return array{share: int, least: int, percent: int}|null share: of 100,000,000 cents that an agent pays, how many go to the people who share. Null when nobody can raise a bonus now */
    public function now(): ?array;
}
