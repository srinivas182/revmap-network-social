<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

use App\Models\User;
use Closure;

/** The only way a module asks AI for words. It counts credits, and gives them back when nothing useful came. */
interface AiDesk
{
    /**
     * @param  string  $rules  how to write
     * @param  string  $facts  the only facts the AI may use
     * @param  int  $words  about how long
     * @param  list<string>  $pictures  webp files the AI looks at
     * @param  (Closure(string): bool)|null  $isGood  an answer that is not good is thrown away, and the credit comes back
     */
    public function ask(User $user, ?int $agencyId, Task $task, string $rules, string $facts, int $words, ?Closure $isGood = null, array $pictures = []): Reply;

    /**
     * Help that SRE pays for, up to a daily limit set by Admin. Null when it is off, over the limit or failed.
     *
     * @param  list<string>  $pictures  webp files the AI looks at
     */
    public function free(Task $task, string $rules, string $facts, int $words, array $pictures = []): ?string;

    /** @return array{on: bool, left: int, costs: array<string, int>} for the button, before anyone presses it */
    public function offer(User $user, ?int $agencyId): array;
}
