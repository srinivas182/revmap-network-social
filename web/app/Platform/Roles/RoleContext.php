<?php

declare(strict_types=1);

namespace App\Platform\Roles;

/** The role a person is using now, and what it lets them do. */
final readonly class RoleContext
{
    /**
     * @param  string  $id  "admin", or the membership's number
     * @param  list<string>|null  $permissions  null means everything the role allows
     */
    public function __construct(
        public string $id,
        public Role $role,
        public bool $approved,
        public string $status = 'active',
        public ?int $agencyId = null,
        public ?string $agencyName = null,
        public ?array $permissions = null,
    ) {}

    public function can(Permission|StaffArea $what): bool
    {
        $fits = $what instanceof StaffArea ? $this->role === Role::Admin : $this->role !== Role::Admin;

        return $fits && ($this->permissions === null || in_array($what->value, $this->permissions, true));
    }

    public function label(): string
    {
        return $this->role->label();
    }
}
