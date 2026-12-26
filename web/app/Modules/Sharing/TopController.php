<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\People\Contracts\Faces;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** The best sharers: for the homes of an agent or agency, and for HQ of the whole platform. */
final class TopController
{
    private const PERIODS = [30, 90, 365];

    public function __construct(private readonly Top $top) {}

    public function mine(#[CurrentUser] User $user, Request $request, CurrentRole $current, HomeLists $lists): Response
    {
        $role = $current->get();
        $isAgency = $role !== null && $role->agencyId !== null && in_array($role->role, [Role::Agency, Role::Staff], true);
        $homes = array_map(fn (array $card): int => (int) $card['id'], $lists->of($isAgency ? 'agency' : 'agent', $isAgency ? (int) $role->agencyId : $user->id, ['buy', 'rent', 'sold', 'let'], 1000));

        return $this->page($request, $homes, $isAgency ? 'the homes of your agency' : 'your homes', '/top-sharers', null);
    }

    public function all(Request $request, Faces $faces): Response
    {
        $since = $this->since($request);
        $rows = User::query()->toBase()->whereNotNull('introduced_by')->where('is_group', false)->where('created_at', '>=', $since)->selectRaw('introduced_by, count(*) as total')->groupBy('introduced_by')->orderByDesc('total')->orderBy('introduced_by')->limit(20)->get();
        $who = $faces->of(array_values($rows->map(fn (stdClass $one): int => (int) $one->introduced_by)->all()));
        $names = User::query()->whereKey(array_keys($who))->pluck('name', 'id');

        return $this->page($request, null, 'every home', '/admin/top-sharers', array_values($rows->filter(fn (stdClass $one): bool => isset($who[(int) $one->introduced_by]))->map(fn (stdClass $one): array => ['id' => (int) $one->introduced_by, ...$who[(int) $one->introduced_by], 'name' => (string) $names[(int) $one->introduced_by], 'link' => "/admin/people/{$one->introduced_by}", 'people' => (int) $one->total])->all()));
    }

    /**
     * @param  list<int>|null  $homes
     * @param  list<array<string, mixed>>|null  $introducers
     */
    private function page(Request $request, ?array $homes, string $of, string $address, ?array $introducers): Response
    {
        $suburb = $request->string('suburb')->limit(80, '')->toString();
        $since = $this->since($request);

        return Inertia::render('sharing/top', [...$this->top->of($homes, $since, $suburb === '' ? null : $suburb), 'days' => $this->days($request), 'suburb' => $suburb === '' ? null : $suburb, 'of' => $of, 'address' => $address, 'introducers' => $introducers,
            'weeks' => $this->weeks($homes)]);
    }

    /**
     * @param  list<int>|null  $homes
     * @return list<array{at: string, total: int}>
     */
    private function weeks(?array $homes): array
    {
        $start = CarbonImmutable::now('Australia/Melbourne')->startOfWeek()->subWeeks(11);
        $found = DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->whereRaw("path ~ '^/property/([a-z0-9-]*-)?[0-9]{1,18}$'")->where('day', '>=', $start->toDateString())->when($homes !== null, fn ($some) => $some->whereIn(DB::raw("(substring(path from '([0-9]+)$'))::bigint"), $homes))
            ->selectRaw("date_trunc('week', day)::date::text as week, count(distinct visitor) as total")->groupBy('week')->pluck('total', 'week');

        return array_map(fn (int $ahead): array => ['at' => $at = $start->addWeeks($ahead)->toDateString(), 'total' => (int) ($found[$at] ?? 0)], range(0, 11));
    }

    private function days(Request $request): int
    {
        return in_array($request->integer('days'), self::PERIODS, true) ? $request->integer('days') : 30;
    }

    private function since(Request $request): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays($this->days($request));
    }
}
