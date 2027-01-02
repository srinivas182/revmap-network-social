<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Assistant\Contracts\WebLook;
use App\Modules\People\Contracts\Field;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class ApprovalsController
{
    public function index(): Response
    {
        $waiting = Check::query()->with(['membership.user', 'membership.agency'])->where('status', 'waiting')->oldest('id')->limit(100)->get();
        $asked = $this->asked($waiting->pluck('membership_id')->all());
        $decided = Check::query()->toBase()->where('decided_at', '>=', now()->subDays(30))
            ->selectRaw("count(*) as total, count(*) filter (where status = 'approved') as approved, avg(extract(epoch from decided_at - created_at)) filter (where decided_by is not null) as seconds")->firstOrFail();

        return Inertia::render('people/approvals', [
            'waiting' => $waiting->map(fn (Check $check): array => $this->row($check, $asked)),
            'total' => Check::query()->where('status', 'waiting')->count(),
            'decided' => (int) $decided->total, 'approved' => (int) $decided->approved,
            'hours' => $decided->seconds === null ? null : round($decided->seconds / 3600, 1),
        ]);
    }

    public function show(Checks $checks, WebLook $web, int $id): Response
    {
        $check = Check::query()->with(['membership.user', 'membership.agency', 'documents'])->findOrFail($id);

        return Inertia::render('people/approval', ['check' => [
            ...$this->row($check, $this->asked([$check->membership_id])),
            'worksIn' => array_map(fn (string $one): string => Field::from($one)->label(), AgentProfile::query()->find($check->membership->user_id)->works_in ?? []),
            'status' => $check->status, 'reason' => $check->reason,
            'tradingName' => $check->trading_name, 'title' => $check->title, 'abn' => $check->abn, 'sameAbn' => $checks->sameAbn($check), 'register' => $check->abn_result, 'licenceNumber' => $check->licence_number, 'licenceState' => $check->licence_state,
            'licenceEnds' => $check->licence_expires_on?->toDateString(), 'keeper' => AgentLinks::REGISTERS[$check->licence_state] ?? null, 'links' => AgentLinks::of($check),
            'hasAi' => $web->isReady(), 'needsPortal' => AgentLinks::needsPortal($check->membership->role),
            'needsLicence' => $check->membership->role->needsLicence(),
            'documents' => $check->documents->map(fn (CheckDocument $file): array => ['id' => $file->id, 'kind' => $file->kind, 'name' => $file->name, 'size' => $file->size]),
        ]]);
    }

    /** Asks the register once more. What it says is kept with the details. */
    public function again(AbnRegister $register, int $id): RedirectResponse
    {
        $check = Check::query()->whereIn('status', ['waiting', 'more'])->findOrFail($id);
        $result = $register->look($check->abn);

        if ($result === null) {
            return back()->withErrors(['abn' => 'ABN Lookup is still off or not answering. Use one of the other three ways.']);
        }

        $check->update(['abn_result' => $result]);

        return back()->with('message', 'The register answered.');
    }

    /** What AI finds on the public web about this ABN. It is shown, never saved as an answer of the register. */
    public function search(AbnSearch $search, int $id): JsonResponse
    {
        $check = Check::query()->findOrFail($id);

        return response()->json($search->look($check->abn) ?? abort(503, 'AI did not answer.'));
    }

    public function decide(Request $request, #[CurrentUser] User $user, Checks $checks, int $id): RedirectResponse
    {
        $check = Check::query()->with('membership.user')->findOrFail($id);
        abort_if($check->membership->user_id === $user->id, 403, 'Someone else must approve you.');

        $input = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'refused', 'more'])],
            'reason' => ['required_unless:decision,approved', 'nullable', 'string', 'min:5', 'max:500'],
            'checked' => [Rule::requiredIf(fn (): bool => $request->input('decision') === 'approved' && $check->membership->role->needsLicence()), 'boolean'],
        ], ['reason.required_unless' => 'Tell them what to do. They will read this.']);

        if ($input['decision'] === 'approved' && $check->membership->role->needsLicence() && ! ($input['checked'] ?? false)) {
            return back()->withErrors(['checked' => 'Look the licence up first, then tick this.']);
        }

        $checks->decide($check, $input['decision'], $input['reason'] ?? null, $user);
        $next = Check::query()->where('status', 'waiting')->oldest('id')->value('id');

        return redirect($next === null ? '/admin/approvals' : "/admin/approvals/{$next}")->with('message', 'Saved. We told them by email.');
    }

    /**
     * The agency that each of these people asked, and that did not answer yet.
     *
     * @param  array<int, mixed>  $memberships
     * @return array<int, string>
     */
    private function asked(array $memberships): array
    {
        return AgencyRequest::query()->with('agency')->whereIn('membership_id', $memberships)->where('status', 'waiting')->orderBy('id')->get()->mapWithKeys(fn (AgencyRequest $one): array => [$one->membership_id => $one->agency->name])->all();
    }

    /**
     * @param  array<int, string>  $asked
     * @return array<string, mixed>
     */
    private function row(Check $check, array $asked): array
    {
        return [
            'id' => $check->id, 'name' => $check->membership->user->name, 'email' => $check->membership->user->email, 'userId' => $check->membership->user_id,
            'role' => $check->membership->role->label(), 'business' => $check->business_name ?? $check->membership->agency?->name,
            'abnOk' => $check->abn_result === null ? null : $check->abn_result['active'], 'sentAt' => $check->created_at->toIso8601String(),
            'waitingHours' => (int) $check->created_at->diffInHours(now()), 'renewal' => $check->membership->status === 'active',
            'agency' => $check->membership->agency?->name, 'asks' => $asked[$check->membership_id] ?? null,
        ];
    }
}
