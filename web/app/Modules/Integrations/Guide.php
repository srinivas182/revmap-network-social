<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

/** How someone who is not a developer connects one service: what it needs, each step, how to see it works, and what to do when it does not. */
final readonly class Guide
{
    /**
     * @param  int  $first  the order in which to connect; 0 when it can wait
     * @param  list<string>  $need
     * @param  list<Step>  $steps
     * @param  list<array{words: string, href?: string, label?: string}>  $after
     * @param  list<array{problem: string, do: string}>  $trouble
     * @param  list<string>  $settings  what else to fill in for this service; shown and saved on the same page
     * @param  bool  $listens  the service must send news to us, so silence means that something is wrong
     */
    public function __construct(
        public string $opens,
        public int $minutes,
        public string $cost,
        public array $steps,
        public array $need = [],
        public array $after = [],
        public array $trouble = [],
        public ?string $live = null,
        public int $first = 0,
        public bool $listens = false,
        public array $settings = [],
    ) {}
}
