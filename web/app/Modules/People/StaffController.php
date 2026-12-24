<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Roles\StaffArea;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: who works at SRE, and which parts of Admin each person may open. */
final class StaffController
{
    public function index(#[CurrentUser] User $by): Response
    {
        return Inertia::render('people/staff', [
            'people' => User::query()->where('is_staff', true)->orderBy('id')->get()->map(fn (User $user): array => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'areas' => $user->staff_areas, 'seenAt' => $user->last_seen_at?->toIso8601String(), 'you' => $user->id === $by->id,
            ]),
            'areas' => array_map(fn (StaffArea $area): array => ['key' => $area->value, 'label' => $area->label()], StaffArea::cases()),
            'mayGive' => $by->staff_areas,
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $by, Messenger $messenger, Audit $audit): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'email:rfc', 'max:255'], 'name' => ['required', 'string', 'max:80'], ...$this->rules($by)]);
        $email = Str::lower($input['email']);
        $user = User::query()->firstOrNew(['email' => $email], ['name' => $input['name']]);
        abort_if($user->is_staff, 422, 'They are already in the SRE team.');
        $user->forceFill(['is_staff' => true, 'staff_areas' => $input['areas'], 'email_verified_at' => $user->email_verified_at])->save();
        $audit->record('staff.added', 'user:'.$user->id, after: ['areas' => $input['areas'] ?? 'all'], reason: $input['reason']);
        $messenger->email($email, new Letter('You can now use SRE Admin', 'Welcome to the SRE team', $user->firstName(), ["{$by->name} gave you access to Social Real Estate Admin. Sign in with this email and we will send you a code."], button: 'Sign in', link: url('/login')));

        return back()->with('message', "{$user->name} was added.");
    }

    public function update(Request $request, #[CurrentUser] User $by, Audit $audit, User $user): RedirectResponse
    {
        $this->mayChange($by, $user);
        $input = $request->validate($this->rules($by));
        $before = $user->staff_areas;
        $user->forceFill(['staff_areas' => $input['areas']])->save();
        $audit->record('staff.areas-changed', 'user:'.$user->id, ['areas' => $before ?? 'all'], ['areas' => $input['areas'] ?? 'all'], $input['reason']);

        return back()->with('message', 'Saved.');
    }

    public function destroy(Request $request, #[CurrentUser] User $by, AccountGuard $guard, Audit $audit, User $user): RedirectResponse
    {
        $this->mayChange($by, $user);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason'];
        $user->forceFill(['is_staff' => false, 'staff_areas' => null])->save();
        $guard->signOutEverywhere($user);
        $audit->record('staff.removed', 'user:'.$user->id, reason: $reason);

        return back()->with('message', "{$user->name} no longer has Admin access.");
    }

    private function mayChange(User $by, User $user): void
    {
        // Nobody changes their own access, so there is always a full Admin left.
        abort_if($user->id === $by->id || ! $user->is_staff, 403, 'Ask another person at SRE to do this for you.');
        abort_if($user->staff_areas === null && $by->staff_areas !== null, 403, 'Only a full Admin can change a full Admin.');
    }

    /** @return array<string, list<mixed>> a person can only give what they hold themselves */
    private function rules(User $by): array
    {
        return [
            'areas' => $by->staff_areas === null ? ['nullable', 'array', 'min:1'] : ['required', 'array', 'min:1'],
            'areas.*' => ['string', 'distinct', Rule::in($by->staff_areas ?? array_column(StaffArea::cases(), 'value'))],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ];
    }
}
