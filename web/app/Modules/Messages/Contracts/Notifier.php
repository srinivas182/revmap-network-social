<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

use App\Models\User;

/** Tells a person something, the way they chose, once. Codes, money and safety go straight by email instead: nobody can switch those off. */
interface Notifier
{
    /** True while this person has not looked at this news. */
    public function isUnread(int $userId, string $key): bool;

    public function tell(User $user, Alert $alert): void;

    /** The person has seen it, so no email or text follows. A part of a key may stand for many: "chat.12." */
    public function seen(int $userId, string $key): void;
}
