<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Whose leads these are, and who may see and change them. Nothing outside a board can ever reach its leads. */
final class Board
{
    /** Where everyone starts. They can change the names, the order and how many there are. */
    private const START = [
        'home' => [['New', 'open'], ['Contacted', 'open'], ['Inspection', 'open'], ['Offer', 'open'], ['Sold', 'won'], ['Not going ahead', 'lost']],
        'own' => [['New', 'open'], ['Contacted', 'open'], ['Appointment', 'open'], ['Proposal', 'open'], ['Won', 'won'], ['Not going ahead', 'lost']],
        'advert' => [['New', 'open'], ['Contacted', 'open'], ['Quoted', 'open'], ['Won', 'won'], ['Lost', 'lost']],
    ];

    public const MOST_STAGES = 10;

    public function __construct(private readonly CurrentRole $current, private readonly AgencyListings $homes) {}

    public static function ofAgency(int $agency): string
    {
        return "a:{$agency}";
    }

    public static function ofPerson(int $user, string $what): string
    {
        return "u:{$user}:{$what}";
    }

    /** The board of the role someone is using now. */
    public function key(User $user): string
    {
        $role = $this->current->get();

        return match (true) {
            $role === null || ! in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser, Role::Seller], true) || ! $role->can(Permission::Leads) => abort(404),
            $role->role === Role::Advertiser => self::ofPerson($user->id, 'advert'),
            $role->agencyId !== null => self::ofAgency($role->agencyId),
            default => self::ofPerson($user->id, 'home'),
        };
    }

    /** An agent sees their own leads, and what people ask about homes they sell with a colleague. The owner and office staff see all of the agency's. */
    public function seesAll(): bool
    {
        $role = $this->current->get();

        return $role === null || $role->agencyId === null || in_array($role->role, [Role::Agency, Role::Staff], true);
    }

    public function agency(): ?int
    {
        return $this->current->get()?->agencyId;
    }

    /** @return Builder<Lead> */
    public function leads(User $user): Builder
    {
        return Lead::query()->where('board', $this->key($user))->when(! $this->seesAll(), fn (Builder $query) => $query->where(fn (Builder $any) => $any->where('agent_id', $user->id)
            ->orWhere(fn (Builder $shared) => $shared->where(['list' => 'ask', 'kind' => 'home'])->whereIn('subject_id', $this->homes->besides($user->id)))));
    }

    public function find(User $user, int $id): Lead
    {
        return $this->leads($user)->with('stage')->findOrFail($id);
    }

    /** @return Collection<int, Stage> in order; made the first time they are needed */
    public static function stages(string $board, string $list = 'ask'): Collection
    {
        $find = fn (): Collection => Stage::query()->where(['board' => $board, 'list' => $list])->orderBy('position')->orderBy('id')->get();
        $stages = $find();

        if ($stages->isNotEmpty()) {
            return $stages;
        }

        return DB::transaction(function () use ($board, $list, $find): Collection {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["leads.board.{$board}"]);

            if ($find()->isEmpty()) {
                foreach (self::START[$list === 'own' ? 'own' : (str_ends_with($board, ':advert') ? 'advert' : 'home')] as $at => [$name, $kind]) {
                    Stage::query()->create(['board' => $board, 'list' => $list, 'name' => $name, 'kind' => $kind, 'position' => $at]);
                }
            }

            return $find();
        });
    }
}
