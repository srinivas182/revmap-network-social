<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

/** What came back from the AI, or why nothing did. */
final readonly class Reply
{
    /** @param string $state done, off, empty, limit or failed */
    public function __construct(public string $state, public ?string $text = null, public ?int $left = null) {}

    public function problem(): ?string
    {
        return match ($this->state) {
            'off' => 'AI is not switched on yet.',
            'empty' => 'Your AI credits are used up for this month.',
            'limit' => 'You have used the credits your agency gave you this month.',
            'failed' => 'The AI did not give a good answer. No credit was used. Please try again.',
            default => null,
        };
    }
}
