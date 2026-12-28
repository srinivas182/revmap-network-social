<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;

/** Whose CRM links these are, and who may change them. */
final class Desk
{
    public function __construct(private readonly CurrentRole $current, private readonly Features $features) {}

    /** An agent who belongs to no agency has nothing to connect yet. */
    public function isAlone(): bool
    {
        return $this->current->get()?->agencyId === null;
    }

    public function agency(): int
    {
        return $this->current->get()->agencyId ?? abort(404);
    }

    /** What this person may see. */
    public function find(int $id, User $user): Connection
    {
        $connection = Connection::query()->where('agency_id', $this->agency())->findOrFail($id);
        abort_unless($connection->user_id === null || $this->isMine($connection, $user), 404);

        return $connection;
    }

    /** What this person may change. */
    public function mine(int $id, User $user): Connection
    {
        $connection = $this->find($id, $user);
        abort_unless($this->isMine($connection, $user), 403);

        return $connection;
    }

    public function isMine(Connection $connection, User $user): bool
    {
        return $this->runsAgency() || ($connection->user_id === $user->id && $this->mayManage($user));
    }

    /** The owner and office staff look after every CRM of the agency. */
    public function runsAgency(): bool
    {
        return in_array($this->current->get()?->role, [Role::Agency, Role::Staff], true);
    }

    public function mayManage(User $user): bool
    {
        return $this->runsAgency() || $this->features->enabled('feeds.agents', $user);
    }

    /** Whose link a new one is. Empty means the whole agency. */
    public function owner(User $user): ?int
    {
        return $this->runsAgency() ? null : $user->id;
    }
}
