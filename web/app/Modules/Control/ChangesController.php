<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Audit\Audit;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\CurrentRole;
use App\Platform\Work\SensitiveChange;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The second person reads what the first one asks, and says yes or no. */
final class ChangesController
{
    public function __construct(private readonly CurrentRole $current) {}

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $change = $this->find($id);

        return Inertia::render('control/change', ['change' => [
            'id' => $change->id, 'title' => $change->title, 'detail' => $change->detail, 'reason' => $change->reason, 'asker' => $change->asker->name, 'isMine' => $change->asked_by === $user->id, 'at' => $change->created_at->toIso8601String(), 'endsAt' => $change->created_at->addDays(7)->toIso8601String(),
            'status' => $change->status, 'answer' => $change->answer, 'decider' => $change->decided_by === null ? null : User::query()->whereKey($change->decided_by)->value('name'),
        ]]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, ModuleRegistry $modules, Container $container, Audit $audit, Notifier $notifier, int $id): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'answer' => ['nullable', Rule::requiredIf(! $request->boolean('ok')), 'string', 'min:3', 'max:300']], ['answer.required' => 'Say why, so they know what to do.']);
        $isGood = (bool) $input['ok'];
        $this->find($id);

        [$change, $words] = DB::transaction(function () use ($id, $user, $input, $isGood, $modules, $container, $audit): array {
            $change = Change::query()->with('asker')->lockForUpdate()->whereKey($id)->firstOrFail();
            abort_if($change->status !== 'waiting', 409, 'This is decided already.');
            // Someone may take back their own question. Agreeing is for another person.
            abort_if($isGood && $change->asked_by === $user->id, 403, 'Another person must agree.');
            // Who asked may have lost their access since then.
            abort_if($isGood && ! $change->asker->is_staff, 409, 'The person who asked does not work here any more.');
            $change->update(['status' => $isGood ? 'done' : ($change->asked_by === $user->id ? 'taken-back' : 'refused'), 'decided_by' => $user->id, 'decided_at' => now(), 'answer' => $input['answer'] ?? null]);
            $audit->record($isGood ? 'change.agreed' : 'change.refused', "change:{$id}", after: ['what' => $change->title, 'asked by' => $change->asker->name], reason: $input['answer'] ?? $change->reason);
            $words = $isGood ? $container->make(self::does($modules, $change->action))->apply($change->data, $change->asker) : 'Nothing was changed.';

            return [$change, $words];
        });

        $change->asked_by === $user->id || $notifier->tell($change->asker, new Alert(AlertKind::Work, "change.{$id}", $isGood ? "Done: {$change->title}" : "Not agreed: {$change->title}", $isGood ? "{$user->name} agreed." : "{$user->name}: {$change->answer}", "/admin/changes/{$id}"));

        return redirect()->to('/admin/work')->with('message', $words);
    }

    /** @return class-string<SensitiveChange> */
    private static function does(ModuleRegistry $modules, string $action): string
    {
        foreach ($modules->all() as $module) {
            if (isset($module->sensitive()[$action])) {
                return $module->sensitive()[$action];
            }
        }

        abort(409, 'This kind of change is not possible any more.');
    }

    private function find(int $id): Change
    {
        $change = Change::query()->with('asker')->whereKey($id)->firstOrFail();
        abort_unless($this->current->get()?->can($change->area) === true, 403);

        return $change;
    }
}
