<?php

declare(strict_types=1);

namespace App\Modules\Network;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\People\Contracts\Faces;
use App\Modules\Sharing\Contracts\ShareLinks;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Modules\Subscriptions\Contracts\SubscriptionShares;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Support\Sheet;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The people a member brought: a list with numbers, a tree, and a first message. */
final class NetworkController
{
    private const PERIODS = ['30', '90', '365', 'all'];

    private const PAGE = 25;

    /** How many people show under one person at a time. */
    private const BRANCH = 20;

    public function __construct(private readonly Family $family, private readonly Faces $faces, private readonly Conversations $talks, private readonly Features $features) {}

    public function index(#[CurrentUser] User $user, Request $request, ShareTrail $trail, ShareLinks $links, SubscriptionShares $shares): Response
    {
        [$period, $role, $search, $ids, $roles] = $this->wanted($user, $request);
        $since = $this->since($period);
        $days = $period === 'all' ? null : (int) $period;
        $before = $days === null ? null : $this->family->direct($user->id, now()->toImmutable()->subDays($days * 2))->where('created_at', '<', $since)->count();
        $all = $this->family->direct($user->id)->count();
        $levels = $this->family->levels($user->id);
        $counts = array_count_values($roles);
        arsort($counts);
        $chosen = array_values(array_filter($ids, fn (int $id): bool => $role === null || ($roles[$id] ?? Role::Buyer->value) === $role));
        $page = max(1, min((int) ceil(count($chosen) / self::PAGE), $request->integer('page', 1)));
        $link = $links->make($user, '/join', 'Join Social Real Estate', 0, remember: false);

        return Inertia::render('network/index', [
            'period' => $period, 'role' => $role, 'search' => $search, 'page' => $page, 'pages' => (int) ceil(count($chosen) / self::PAGE), 'found' => count($chosen),
            'all' => $all, 'now' => count($ids), 'before' => $before, 'further' => array_sum($levels) - ($levels[1] ?? 0),
            'here' => $this->family->direct($user->id)->where('last_seen_at', '>=', now()->subDays(30))->count(), 'opened' => $trail->numbers($user->id)['people'],
            'roles' => array_map(fn (string $key): array => ['key' => $key, 'label' => Role::from($key)->label(), 'total' => $counts[$key]], array_keys($counts)),
            'weeks' => $this->weeks($user->id), 'people' => $this->rows($user, array_slice($chosen, ($page - 1) * self::PAGE, self::PAGE)),
            'subscriptions' => $this->subscriptions($shares->of($user->id)),
            'by' => $this->by($user), 'forGroups' => (object) $trail->broughtForGroups($user->id), 'link' => $link['link'], 'ad' => $link['ad'], 'mayWrite' => $this->features->enabled('inbox.on', $user),
        ]);
    }

    /**
     * Who paid, as this member may see them: a first name and one letter.
     *
     * @param  array{on: bool, levels: list<string>, ready: int, coming: int, payments: list<array{id: int, person: int, level: int, share: string, cents: int, at: string, readyAt: string, isReady: bool}>}  $all
     * @return array<string, mixed>|null
     */
    private function subscriptions(array $all): ?array
    {
        $faces = $this->faces->of(array_column($all['payments'], 'person'));

        return ! $all['on'] ? null : [...$all, 'payments' => array_map(fn (array $one): array => [...$one, 'person' => $faces[$one['person']]['name'] ?? 'Somebody', 'label' => $faces[$one['person']]['label'] ?? '', 'at' => CarbonImmutable::parse($one['at'])->toIso8601String(), 'readyAt' => CarbonImmutable::parse($one['readyAt'])->toIso8601String()], $all['payments'])];
    }

    public function table(#[CurrentUser] User $user, Request $request): StreamedResponse
    {
        [, $role, , $ids, $roles] = $this->wanted($user, $request);
        $chosen = array_values(array_filter($ids, fn (int $id): bool => $role === null || ($roles[$id] ?? Role::Buyer->value) === $role));

        return Sheet::download('sre-my-network.csv', ['Name', 'Role', 'Joined', 'After', 'People they brought'], array_map(fn (array $one): array => [$one['name'], $one['label'], substr($one['at'], 0, 10), $one['from'] ?? 'My own link', $one['brought']], array_merge(...[[], ...array_map(fn (array $some): array => $this->rows($user, $some), array_chunk($chosen, 500))])));
    }

    public function tree(#[CurrentUser] User $user): Response
    {
        $levels = $this->family->levels($user->id);
        $me = $this->faces->of([$user->id])[$user->id];

        return Inertia::render('network/tree', [
            'me' => [...$me, 'id' => $user->id, 'name' => $user->name, 'brought' => $levels[1] ?? 0], 'levels' => array_map(fn (int $level): int => $levels[$level] ?? 0, range(1, Family::DEPTH)),
            'by' => $this->by($user), 'first' => $this->under($user, $user->id, 1, 0), 'mayWrite' => $this->features->enabled('inbox.on', $user),
        ]);
    }

    /** @return array{name: string, label: string}|null whose link this member came with. Only that one person, never who stands higher */
    private function by(User $user): ?array
    {
        $face = $user->introduced_by === null ? null : ($this->faces->of([$user->introduced_by])[$user->introduced_by] ?? null);

        return $face === null ? null : ['name' => $face['name'], 'label' => $face['label']];
    }

    /** The people under one person. Asked only when someone opens that person. */
    public function branch(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $level = $id === $user->id ? 0 : $this->family->level($user->id, $id);
        // Someone else's people are not there, as if the page did not exist.
        abort_if($level === null || $level >= Family::DEPTH, 404);

        return response()->json($this->under($user, $id, $level + 1, max(0, $request->integer('after'))));
    }

    /** Only to people they brought themselves, and to the person who brought them. */
    public function message(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $words = trim((string) $request->validate(['words' => ['required', 'string', 'min:2', 'max:600']], ['words.required' => 'Write something first.', 'words.min' => 'Write a little more.'])['words']);
        $person = $user->introduced_by === $id ? User::query()->findOrFail($id) : $this->family->direct($user->id)->whereKey($id)->firstOrFail();
        $thread = $this->talks->between($user, $person, $words);

        if ($thread === null) {
            // It does not say who blocked whom.
            throw ValidationException::withMessages(['words' => 'You cannot write to this person now.']);
        }

        return redirect("/messages/{$thread}");
    }

    /** @return array{string, string|null, string, list<int>, array<int, string>} period, role, search, the people, and what each of them is */
    private function wanted(User $user, Request $request): array
    {
        $period = (string) $request->query('period', '90');
        $period = in_array($period, self::PERIODS, true) ? $period : '90';
        $role = Role::tryFrom((string) $request->query('role'))?->value;
        $search = trim((string) $request->string('search')->limit(40, ''));
        $ids = array_values($this->family->direct($user->id, $this->since($period))->when($search !== '', fn ($some) => $some->whereRaw("split_part(name, ' ', 1) ilike ?", [addcslashes($search, '%_\\').'%']))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(5000)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());

        return [$period, $role, $search, $ids, $this->faces->roles($ids) + array_fill_keys($ids, Role::Buyer->value)];
    }

    private function since(string $period): ?CarbonImmutable
    {
        return $period === 'all' ? null : CarbonImmutable::now()->subDays((int) $period);
    }

    /** @return list<array{at: string, total: int}> the last twelve weeks */
    private function weeks(int $userId): array
    {
        $start = CarbonImmutable::now('Australia/Melbourne')->startOfWeek()->subWeeks(11);
        $found = $this->family->direct($userId, $start)->toBase()->selectRaw("date_trunc('week', created_at at time zone 'Australia/Melbourne')::date::text as week, count(*) as total")->groupBy('week')->pluck('total', 'week');

        return array_map(fn (int $ahead): array => ['at' => $at = $start->addWeeks($ahead)->toDateString(), 'total' => (int) ($found[$at] ?? 0)], range(0, 11));
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, name: string, role: string, label: string, photo: string|null, link: string|null, isOpen: bool, at: string, from: string|null, brought: int, thread: int|null}>
     */
    private function rows(User $user, array $ids): array
    {
        $faces = $this->faces->of($ids);
        $joined = User::query()->toBase()->whereIn('users.id', $ids)->pluck('created_at', 'id');
        $from = $this->features->enabled('module.sharing', $user) ? app(ShareTrail::class)->broughtBy($ids) : [];
        $brought = $this->family->brought($ids);
        $threads = $this->talks->with($user->id, $ids);

        return array_values(array_map(fn (int $id): array => ['id' => $id, ...$faces[$id], 'at' => CarbonImmutable::parse((string) $joined[$id])->toIso8601String(), 'from' => $from[$id] ?? null, 'brought' => $brought[$id] ?? 0, 'thread' => $threads[$id] ?? null], array_filter($ids, fn (int $id): bool => isset($faces[$id]))));
    }

    /** @return array{people: list<array<string, mixed>>, more: int} */
    private function under(User $user, int $parent, int $level, int $after): array
    {
        $ids = array_values($this->family->direct($parent)->orderBy('created_at')->orderBy('id')->offset($after)->limit(self::BRANCH)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        $faces = $this->faces->of($ids);
        $joined = User::query()->toBase()->whereIn('id', $ids)->pluck('created_at', 'id');
        $brought = $level < Family::DEPTH ? $this->family->brought($ids) : [];
        // Writing is only for the first level. The others belong to somebody else.
        $threads = $level === 1 ? $this->talks->with($user->id, $ids) : [];

        return [
            'people' => array_values(array_map(fn (int $id): array => ['id' => $id, ...$faces[$id], 'level' => $level, 'at' => CarbonImmutable::parse((string) $joined[$id])->toIso8601String(), 'brought' => $brought[$id] ?? 0, 'thread' => $threads[$id] ?? null], array_filter($ids, fn (int $id): bool => isset($faces[$id])))),
            'more' => max(0, $this->family->direct($parent)->count() - $after - count($ids)),
        ];
    }
}
