<?php

declare(strict_types=1);

namespace App\Modules\Health;

final readonly class CheckResult
{
    public function __construct(public Status $status, public string $message) {}
}
