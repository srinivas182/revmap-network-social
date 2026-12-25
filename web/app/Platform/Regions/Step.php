<?php

declare(strict_types=1);

namespace App\Platform\Regions;

/** One thing a region needs, counted live. */
final readonly class Step
{
    public function __construct(public string $key, public string $label, public int $have, public int $goal, public string $words, public ?string $href = null, public bool $isMust = false, public int $order = 50) {}

    public function isDone(): bool
    {
        return $this->have >= $this->goal;
    }

    /** @return array{key: string, label: string, have: int, goal: int, words: string, href: string|null, must: bool, done: bool} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'have' => $this->have, 'goal' => $this->goal, 'words' => $this->words, 'href' => $this->href, 'must' => $this->isMust, 'done' => $this->isDone()];
    }
}
