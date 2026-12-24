<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Events\DomainEvent;

/** A role was approved, paused, refused or ended. */
final readonly class RoleChanged implements DomainEvent
{
    public function __construct(
        public int $userId,
        public int $membershipId,
        public string $role,
        public ?int $agencyId,
        public string $status,
    ) {}

    public static function name(): string
    {
        return 'people.role-changed';
    }

    public function payload(): array
    {
        return ['user_id' => $this->userId, 'membership_id' => $this->membershipId, 'role' => $this->role, 'agency_id' => $this->agencyId, 'status' => $this->status];
    }
}
