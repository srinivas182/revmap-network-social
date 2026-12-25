<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

use App\Models\User;

/** Puts a question in front of SRE, with an owner and a time to answer. */
interface HelpDesk
{
    /** @param string $topic start, buy, agents, money, safety or other */
    public function open(?User $user, string $name, ?string $email, string $topic, string $title, string $words): int;

    /** Something changed that whoever looks after it must know. */
    public function add(int $id, string $words): void;
}
