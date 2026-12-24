<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

use App\Models\User;

/** The only way a module asks AI for words. It counts credits, and gives them back when nothing useful came. */
interface AiDesk
{
    /**
     * @param  string  $rules  how to write
     * @param  string  $facts  the only facts the AI may use
     * @param  int  $words  about how long
     */
    public function ask(User $user, ?int $agencyId, Task $task, string $rules, string $facts, int $words): Reply;

    /** Help that SRE pays for, up to a daily limit set by Admin. Null when it is off, over the limit or failed. */
    public function free(Task $task, string $rules, string $facts, int $words): ?string;

    /** @return array{on: bool, left: int, costs: array<string, int>} for the button, before anyone presses it */
    public function offer(User $user, ?int $agencyId): array;
}
