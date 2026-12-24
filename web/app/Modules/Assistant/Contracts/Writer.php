<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

/** Talks to the AI service. Modules use AiDesk, never this. */
interface Writer
{
    public function isReady(): bool;

    /** @return array{text: string, in: int, out: int}|null null when the AI is off or not answering */
    public function write(string $rules, string $facts, int $words): ?array;
}
