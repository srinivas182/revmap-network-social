<?php

declare(strict_types=1);

namespace App\Modules\Ideas\Contracts;

/** Puts a fault that our monitor found in the same list as what people tell us. */
interface FaultDesk
{
    /** @return int|null its number, or null when ideas and issues are switched off */
    public function open(string $title, string $words, ?string $page, string $severity): ?int;

    /** It happened again. When we said that it was fixed, it opens again. */
    public function again(int $ideaId, string $why): void;
}
