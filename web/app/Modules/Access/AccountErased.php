<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Platform\Events\DomainEvent;

/** Someone closed their account, and 14 days have passed. Each module removes what it holds about them. */
final readonly class AccountErased implements DomainEvent
{
    public function __construct(public int $userId) {}

    public static function name(): string
    {
        return 'account.erased';
    }

    public function payload(): array
    {
        return ['user_id' => $this->userId];
    }
}
