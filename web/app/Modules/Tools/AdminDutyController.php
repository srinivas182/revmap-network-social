<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** HQ keeps the tables of the states right. */
final class AdminDutyController
{
    public function index(Duty $duty): Response
    {
        $order = array_flip(array_keys(Duty::NAMES));

        return Inertia::render('tools/duty', [
            'rates' => DB::table('duty_rates')->leftJoin('users', 'users.id', '=', 'checked_by')->get(['duty_rates.*', 'users.name as by'])->sortBy(fn (object $one): string => $order[$one->state].$one->kind)->map(fn (object $one): array => ['id' => $one->id, 'state' => $one->state, 'name' => Duty::NAMES[$one->state], 'kind' => $one->kind, 'bands' => json_decode((string) $one->bands, true), 'source' => $one->source, 'checked' => $one->checked_on, 'by' => $one->by, 'late' => ToolsWork::isLate((string) $one->checked_on)])->values(),
            'examples' => array_map(fn (string $state): array => ['state' => $state, 'sum' => $duty->of($state, 750_000, 'let')['sum']], array_keys(Duty::NAMES)),
        ]);
    }

    public function update(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $input = $request->validate(['bands' => ['required', 'array', 'min:1', 'max:12'], 'bands.*.over' => ['required', 'integer', 'min:0', 'distinct'], 'bands.*.base' => ['required', 'numeric', 'min:0'], 'bands.*.per' => ['required', 'numeric', 'between:0,20'], 'bands.*.whole' => ['nullable', 'boolean'], 'source' => ['required', 'url:https', 'max:250']], ['bands.*.over.distinct' => 'Two rows start at the same price.']);
        $before = DB::table('duty_rates')->where('id', $id)->first() ?? abort(404);
        $bands = array_map(fn (array $one): array => ['over' => (int) $one['over'], 'base' => (float) $one['base'], 'per' => (float) $one['per'], ...($one['whole'] ?? false) ? ['whole' => true] : []], $input['bands']);
        usort($bands, fn (array $a, array $b): int => $a['over'] <=> $b['over']);
        DB::table('duty_rates')->where('id', $id)->update(['bands' => json_encode($bands), 'source' => $input['source'], 'checked_on' => today('Australia/Melbourne')->toDateString(), 'checked_by' => $user->id, 'updated_at' => now()]);
        $audit->record('tools.duty', "duty:{$before->state}.{$before->kind}", ['bands' => $before->bands], ['bands' => json_encode($bands)]);

        return back()->with('message', 'Saved and checked today.');
    }
}
