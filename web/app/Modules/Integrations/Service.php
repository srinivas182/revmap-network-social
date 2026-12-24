<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use Closure;

/** Describes one outside service: what to enter, how to set it up, how to test it. */
final readonly class Service
{
    /**
     * @param  list<Field>  $fields
     * @param  list<string>  $steps
     * @param  (Closure(array<string, string>): TestResult)|null  $test
     * @param  bool  $onlyOne  switching this on switches the others in its group off
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $group,
        public string $purpose,
        public array $fields = [],
        public array $steps = [],
        public ?Closure $test = null,
        public ?string $planned = null,
        public bool $onlyOne = false,
    ) {}
}
