<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\StaffArea;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** One queue for everything that waits for SRE. Each person sees only the parts they may open. */
final class WorkController
{
    public function __construct(private readonly WorkList $list, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $show = in_array($request->query('show'), ['mine', 'late'], true) ? $request->query('show') : 'all';
        $kind = (string) $request->string('kind')->limit(40, '');
        $items = array_filter($this->list->refresh(), fn (WorkItem $one): bool => $this->may($one));
        $rows = DB::table('work_items')->whereIn('key', array_keys($items))->get()->keyBy('key');
        $staff = WorkList::staff();
        $all = collect($items)->map(function (WorkItem $one) use ($rows, $staff): array {
            $row = $rows->get($one->key);
            $due = CarbonImmutable::parse($row->due_at ?? $one->since->addHours($one->hours));

            return [
                'key' => $one->key, 'kind' => $one->kind, 'title' => $one->title, 'detail' => $one->detail, 'href' => $one->href, 'since' => $one->since->toIso8601String(), 'dueAt' => $due->toIso8601String(), 'isLate' => $due->isPast(),
                'ownerId' => $row?->owner_id, 'owner' => $row?->owner_id === null ? null : ($staff[$row->owner_id]->name ?? null), 'mayOwn' => $staff->filter(fn (User $person): bool => WorkList::fits($person, $one))->pluck('name', 'id'),
            ];
        })->sortBy('dueAt')->values();
        $areas = array_values(array_unique(array_map(fn (StaffArea $one): string => $one->value, array_filter(StaffArea::cases(), fn (StaffArea $one): bool => $this->current->get()?->can($one) === true))));
        $done = DB::table('work_items')->whereIn('area', $areas)->where('done_at', '>', now()->subDays(30))->selectRaw('count(*) as total, count(*) filter (where done_at <= due_at) as good, percentile_cont(0.5) within group (order by extract(epoch from done_at - since)) as wait')->firstOrFail();
        $days = DB::table('work_items')->whereIn('area', $areas)->where('done_at', '>=', today()->subDays(13))->selectRaw('done_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');

        return Inertia::render('control/work', [
            'show' => $show, 'kind' => $kind, 'me' => $user->id,
            'items' => $all->when($show === 'mine', fn ($rows) => $rows->where('ownerId', $user->id))->when($show === 'late', fn ($rows) => $rows->where('isLate', true))->when($kind !== '', fn ($rows) => $rows->where('kind', $kind))->take(200)->values(),
            'kinds' => $all->countBy('kind')->map(fn (int $total, string $label): array => ['label' => $label, 'value' => $total])->sortBy(fn (array $one): array => [in_array($one['label'], ['New member', 'New licence'], true) ? 0 : 1, -$one['value']])->values(),
            'numbers' => ['waiting' => $all->count(), 'mine' => $all->where('ownerId', $user->id)->count(), 'late' => $all->where('isLate', true)->count(), 'done' => (int) $done->total, 'good' => (int) $done->total === 0 ? null : (int) round(100 * (int) $done->good / (int) $done->total), 'wait' => $done->wait === null ? null : (int) round((float) $done->wait / 60)],
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
        ]);
    }

    public function give(#[CurrentUser] User $user, Request $request, Notifier $notifier, string $key): RedirectResponse
    {
        $item = $this->list->items()[$key] ?? abort(404);
        abort_unless($this->may($item), 403);
        $to = WorkList::staff()->get((int) $request->validate(['owner' => ['required', 'integer']])['owner']);

        if ($to === null || ! WorkList::fits($to, $item)) {
            throw ValidationException::withMessages(['owner' => 'This person may not decide it.']);
        }

        DB::table('work_items')->where('key', $key)->update(['owner_id' => $to->id]);
        $to->id === $user->id || $notifier->tell($to, new Alert(AlertKind::Work, "work.{$key}.given.".now()->timestamp, "{$user->firstName()} gave you: {$item->title}", $item->kind, $item->href));

        return back()->with('message', $to->id === $user->id ? 'It is yours.' : "{$to->name} has it now.");
    }

    private function may(WorkItem $item): bool
    {
        return $this->current->get()?->can($item->area) === true;
    }
}
