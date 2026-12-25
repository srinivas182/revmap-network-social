<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Builder;

/** Who may open which conversation, and as what. Everything else is not found. */
final class Door
{
    /** @var array<int, list<int>> */
    private array $agencies = [];

    public function __construct(private readonly CurrentRole $current) {}

    /** @return Builder<Thread> */
    public function threads(User $user): Builder
    {
        $runs = $this->runs();

        return Thread::query()->where(fn (Builder $any) => $any
            ->whereExists(fn ($people) => $people->from('thread_people')->whereColumn('thread_id', 'threads.id')->where('user_id', $user->id)->where(fn ($one) => $one->whereIn('side', ['asker', 'owner'])->orWhereNull('threads.agency_id')->orWhereIn('threads.agency_id', $this->agencies($user))))
            ->when($runs !== null, fn (Builder $query) => $query->orWhere('agency_id', $runs)));
    }

    /** @return array{Thread, Side} */
    public function open(User $user, int $id): array
    {
        $thread = $this->threads($user)->whereKey($id)->firstOrFail();
        $side = Side::from($thread->people()[$user->id]['side'] ?? 'agent');

        return [$thread, $side];
    }

    /** The owner and office staff read along with their team, in the role for that agency. */
    private function runs(): ?int
    {
        $role = $this->current->get();

        return $role !== null && $role->agencyId !== null && $role->status === 'active' && in_array($role->role, [Role::Agency, Role::Staff], true) && $role->can(Permission::Messages) ? $role->agencyId : null;
    }

    /** @return list<int> agencies where this person may still answer messages */
    private function agencies(User $user): array
    {
        return $this->agencies[$user->id] ??= array_values(array_filter(array_map(fn (RoleContext $one): ?int => $one->status === 'active' && $one->can(Permission::Messages) ? $one->agencyId : null, $this->current->all($user))));
    }
}
