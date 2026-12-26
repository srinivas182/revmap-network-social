<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use Closure;

/** Describes one outside service: what to enter, how to set it up, how to test it. */
final readonly class Service
{
    /**
     * @param  list<Field>  $fields
     * @param  (Closure(array<string, string>): TestResult)|null  $test
     * @param  string|null  $page  a page of its own that does more than the usual one
     * @param  bool  $onlyOne  switching this on switches the others in its group off
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $group,
        public string $purpose,
        public array $fields = [],
        public ?Closure $test = null,
        public ?string $planned = null,
        public bool $onlyOne = false,
        public ?string $page = null,
    ) {}
}
