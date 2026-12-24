<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Admin: how much AI is used, by whom, and credits given by hand. */
final class AdminCreditsController
{
    public function index(AgencyDirectory $directory, Credits $credits, Writer $writer, Features $features): Response
    {
        $month = fn () => DB::table('ai_uses')->where('task', '<>', 'added')->where('created_at', '>=', Credits::monthStart());
        $sum = $month()->selectRaw("coalesce(-sum(free + extra) filter (where status <> 'returned'), 0) as credits, count(*) filter (where status = 'done') as done, count(*) filter (where status = 'returned') as returned, coalesce(sum(tokens_in), 0) as tokens_in, coalesce(sum(tokens_out), 0) as tokens_out")->first();
        $used = $month()->where('status', '<>', 'returned')->selectRaw('purse_id, -sum(free + extra) as total')->groupBy('purse_id');
        $purses = DB::table('ai_purses')->leftJoinSub($used, 'used', 'used.purse_id', '=', 'ai_purses.id')->orderByRaw('asked_at is null')->orderByRaw('coalesce(total, 0) desc')->orderBy('ai_purses.id')->limit(100)->get(['ai_purses.*', 'total']);
        $agencies = $directory->names(array_values($purses->pluck('agency_id')->filter()->all()));
        $people = User::query()->whereKey($purses->pluck('user_id')->filter())->pluck('name', 'id');
        $days = DB::table('ai_uses')->where('task', '<>', 'added')->where('status', 'done')->where('created_at', '>=', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');

        return Inertia::render('assistant/admin', [
            'ready' => $writer->isReady(), 'audience' => $features->audience('assistant.tools')->label(),
            'credits' => (int) ($sum->credits ?? 0), 'done' => (int) ($sum->done ?? 0), 'returned' => (int) ($sum->returned ?? 0), 'tokens' => (int) (($sum->tokens_in ?? 0) + ($sum->tokens_out ?? 0)),
            'purses' => $purses->map(fn (stdClass $one): array => ['id' => $one->id, 'name' => $one->agency_id === null ? ($people[$one->user_id] ?? '') : ($agencies[$one->agency_id] ?? ''), 'agency' => $one->agency_id !== null, 'free' => $one->free, 'extra' => $one->extra, 'used' => (int) $one->total, 'asked' => $one->asked_at !== null]),
            'tasks' => array_map(fn (Task $task): array => ['label' => $task->label(), 'value' => $month()->where(['status' => 'done', 'task' => $task->value])->count(), 'cost' => $credits->costs()[$task->value]], Task::cases()),
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
            'free' => ['agency' => $credits->freeEachMonth(true), 'person' => $credits->freeEachMonth(false)],
        ]);
    }

    public function add(Request $request, #[CurrentUser] User $by, Credits $credits, Audit $audit, int $id): RedirectResponse
    {
        $purse = Purse::query()->findOrFail($id);
        $input = $request->validate(['credits' => ['required', 'integer', 'min:1', 'max:10000'], 'reason' => ['required', 'string', 'min:3', 'max:300']]);
        $credits->add($purse, (int) $input['credits'], 'Given by Social Real Estate', $by);
        $audit->record('ai.credits-added', $purse->agency_id === null ? "user:{$purse->user_id}" : "agency:{$purse->agency_id}", after: ['credits' => (int) $input['credits']], reason: $input['reason']);

        return back()->with('message', "{$input['credits']} credits added.");
    }
}
