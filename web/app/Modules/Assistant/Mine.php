<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Builder as Eloquent;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Whose chats and calls someone may see: their own, or all of the agency when they run it. */
final readonly class Mine
{
    /** @param list<int> $agents */
    private function __construct(public int $user, public array $agents, public ?int $agency) {}

    public static function of(User $user, ?RoleContext $role): self
    {
        $isBoss = $role?->agencyId !== null && in_array($role->role, [Role::Agency, Role::Staff], true) && $role->can(Permission::Leads);

        return new self($user->id, $isBoss ? array_values(array_unique([$user->id, ...array_keys(app(AgencyDirectory::class)->everyone((int) $role->agencyId))])) : [$user->id], $isBoss ? $role->agencyId : null);
    }

    /** Questions asked on their homes and page, and by people who came through their link. */
    public function answers(): Builder
    {
        return DB::table('ai_answers')->where(fn (Builder $any) => $any->whereIn('agent_id', $this->agents)->orWhere('link_user_id', $this->user));
    }

    /** @return Eloquent<Call> calls that they make themselves, so they may see who it is */
    public function calls(): Eloquent
    {
        return Call::query()->where('kind', '<>', 'sre')->where(fn (Eloquent $any) => $any->whereIn('agent_id', $this->agency === null ? $this->agents : [])->when($this->agency !== null, fn (Eloquent $query) => $query->orWhere('agency_id', $this->agency)));
    }

    /** @return Eloquent<Call> also those that someone else makes, after a visitor came through their link */
    public function brought(): Eloquent
    {
        return Call::query()->where(fn (Eloquent $any) => $any->whereIn('agent_id', $this->agents)->orWhere('link_user_id', $this->user)->when($this->agency !== null, fn (Eloquent $query) => $query->orWhere('agency_id', $this->agency)));
    }
}
