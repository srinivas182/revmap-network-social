<?php

declare(strict_types=1);

namespace App\Modules\Health;

interface Check
{
    public function name(): string;

    /** May throw. The monitor turns an error into "down". */
    public function run(): CheckResult;
}
