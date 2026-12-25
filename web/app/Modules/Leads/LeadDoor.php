<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Platform\Roles\OpensPages;

/** Which of a person's roles a lead belongs to. */
final readonly class LeadDoor implements OpensPages
{
    public function __construct(private Board $board) {}

    public function mayOpen(User $user, int $id): bool
    {
        return $this->board->leads($user)->whereKey($id)->exists();
    }
}
