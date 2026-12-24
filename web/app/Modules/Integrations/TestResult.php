<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

final readonly class TestResult
{
    public function __construct(public bool $ok, public string $message) {}
}
