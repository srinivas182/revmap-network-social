<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The Australian Business Register. */
interface BusinessRegister
{
    /** The 11 digits, or null when they cannot be an ABN. */
    public function tidy(string $abn): ?string;

    /** @return array{found: bool, active: bool, name: string|null, type: string|null, state: string|null, gst: bool}|null null when the register is off or does not answer */
    public function look(string $abn): ?array;
}
