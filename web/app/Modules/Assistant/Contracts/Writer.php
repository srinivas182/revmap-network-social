<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

/** Drafts words for a person to check. It never publishes anything. */
interface Writer
{
    /** Null when the AI is off or not answering, so the caller can use its own draft. */
    public function write(string $rules, string $facts, int $words): ?string;
}
