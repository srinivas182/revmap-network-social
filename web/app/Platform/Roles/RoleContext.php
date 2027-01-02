<?php

declare(strict_types=1);

namespace App\Platform\Roles;

/** The role a person is using now, and what it lets them do. */
final readonly class RoleContext
{
    /** SRE paused this role. Unlike a licence that ended, nothing in it works until SRE opens it again. */
    public const STOPPED = 'stopped';

    public const STOPPED_WORDS = 'SRE paused this role. Nothing is deleted. Please write to SRE Support.';

    /**
     * @param  string  $id  "admin", or the membership's number
     * @param  list<string>|null  $permissions  null means everything the role allows
     * @param  bool  $wasApproved  SRE said yes at least once; a role that is paused for a new licence keeps its work
     * @param  bool  $paysOwn  this person buys packages with their own money, not the agency's
     */
    public function __construct(
        public string $id,
        public Role $role,
        public bool $approved,
        public string $status = 'active',
        public ?int $agencyId = null,
        public ?string $agencyName = null,
        public ?array $permissions = null,
        public bool $paysOwn = false,
        public bool $wasApproved = true,
    ) {}

    /** The same role, for something that this person pays alone. */
    public function paying(): self
    {
        return new self($this->id, $this->role, $this->approved, $this->status, $this->agencyId, $this->agencyName, $this->permissions, true, $this->wasApproved);
    }

    public function can(Permission|StaffArea $what): bool
    {
        $fits = $what instanceof StaffArea ? $this->role === Role::Admin : $this->role !== Role::Admin;

        // Someone who pays with their own money may always see and pay their own bills.
        return $fits && ($this->permissions === null || in_array($what->value, $this->permissions, true) || ($what === Permission::Billing && $this->paysOwn)
            // Whoever may spend the agency's money may of course pay for a home.
            || ($what === Permission::Publish && ($this->paysOwn || $this->maySpend())));
    }

    /** May spend the agency's money. */
    public function maySpend(): bool
    {
        return $this->permissions === null || in_array(Permission::Billing->value, $this->permissions, true);
    }

    public function isStopped(): bool
    {
        return $this->status === self::STOPPED;
    }

    public function label(): string
    {
        return $this->role->label();
    }
}
