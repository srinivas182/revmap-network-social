<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** HQ: every agency, who owns it, and how far it is. */
final class AgenciesController
{
    /** What HQ may choose => how the role of the owner stands. */
    private const STATES = ['waiting' => ['todo', 'waiting', 'refused', 'more'], 'active' => ['active'], 'paused' => ['paused', RoleContext::STOPPED]];

    public function __invoke(Request $request): Response
    {
        $search = trim((string) $request->string('search')->limit(80, ''));
        $state = array_key_exists((string) $request->query('state'), self::STATES) ? (string) $request->query('state') : '';
        $like = '%'.addcslashes($search, '%_\\').'%';
        $digits = (string) preg_replace('/\D/', '', $search);

        $all = fn (): Builder => DB::table('agencies')->join('users', 'users.id', '=', 'agencies.owner_id')
            ->join('memberships', fn ($join) => $join->on('memberships.agency_id', '=', 'agencies.id')->on('memberships.user_id', '=', 'agencies.owner_id')->where('memberships.role', Role::Agency->value))->where('memberships.status', '<>', 'ended');
        $rows = $all()->when($state !== '', fn (Builder $query) => $query->whereIn('memberships.status', self::STATES[$state] ?? []))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('agencies.name', $like)->orWhereLike('users.name', $like)->orWhereLike('users.email', $like)->when(strlen($digits) >= 4, fn (Builder $query) => $query->orWhereLike('agencies.abn', "%{$digits}%"))))
            ->select(['agencies.id', 'agencies.name', 'agencies.abn', 'agencies.owner_id', 'agencies.created_at', 'users.name as owner', 'users.email', 'memberships.id as membership', 'memberships.status'])
            ->selectSub(DB::table('memberships as team')->whereColumn('team.agency_id', 'agencies.id')->where('team.status', 'active')->where('team.role', '<>', Role::Agency->value)->selectRaw('count(distinct team.user_id)'), 'people')
            ->selectSub(DB::table('listings')->whereColumn('listings.agency_id', 'agencies.id')->whereIn('listings.status', ['active', 'under_offer', 'coming_soon', 'early_access'])->selectRaw('count(*)'), 'homes')
            ->orderByRaw("memberships.status = 'waiting' desc")->orderByDesc('agencies.id')->simplePaginate(25)->withQueryString();
        $counts = $all()->selectRaw('memberships.status, count(*) as total')->groupBy('memberships.status')->pluck('total', 'status');
        $checks = Check::query()->where('status', 'waiting')->whereIn('membership_id', array_column($rows->items(), 'membership'))->pluck('id', 'membership_id');

        return Inertia::render('people/agencies', [
            'search' => $search, 'state' => $state, 'total' => (int) $counts->sum(), 'older' => $rows->nextPageUrl(), 'newer' => $rows->previousPageUrl(),
            'counts' => array_map(fn (array $some): int => (int) $counts->only($some)->sum(), self::STATES),
            'agencies' => array_map(fn (stdClass $one): array => [
                'id' => (int) $one->id, 'name' => (string) $one->name, 'abn' => $one->abn, 'owner' => ['id' => (int) $one->owner_id, 'name' => (string) $one->owner, 'email' => (string) $one->email], 'people' => (int) $one->people, 'homes' => (int) $one->homes,
                'status' => (string) $one->status, 'check' => $checks[$one->membership] ?? null, 'joinedAt' => (string) $one->created_at,
            ], $rows->items()),
        ]);
    }
}
