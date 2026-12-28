<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\RightRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Login As, and adding another role to the same account. */
final class RolesController
{
    public function __construct(private readonly People $people, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, Wardrobe $wardrobe): Response
    {
        return Inertia::render('people/roles', [
            'mine' => $wardrobe->mine($user), 'open' => $wardrobe->open($user),
            'agencies' => Membership::query()->with('agency')->where('user_id', $user->id)->whereNotNull('agency_id')->where('role', '<>', Role::Agency->value)->where('status', '<>', 'ended')->get()->map(fn (Membership $one): array => ['id' => $one->id, 'agency' => $one->agency?->name, 'role' => $one->role->label(), 'leavesOn' => $one->leaves_on?->toDateString()]),
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $user, RoleRules $rules): RedirectResponse
    {
        $role = Role::from($request->validate(['role' => ['required', Rule::in(array_column(Role::open(), 'value'))]])['role']);
        $why = $rules->against($user, $role);

        if ($why !== null) {
            throw ValidationException::withMessages(['role' => $why]);
        }

        $membership = $this->people->add($user, $role);
        $this->current->refresh();
        $this->current->switchTo($user, (string) $membership->id);

        return redirect($membership->status === 'active' ? '/dashboard' : "/checks/{$membership->id}")->with('message', "You are now using {$role->label()}.");
    }

    /** Someone chose the wrong role. Only one that never opened can go: nothing hangs on it yet. */
    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $membership = Membership::query()->with('agency')->where('user_id', $user->id)->where('status', '<>', 'ended')->findOrFail($id);
        abort_unless(Wardrobe::mayDrop($membership->context()), 404);
        $membership->checks()->whereIn('status', ['waiting', 'more'])->update(['status' => 'replaced']);
        $this->people->setStatus($membership, 'ended', 'They took the role away before it opened');
        $this->current->refresh();

        return redirect('/roles')->with('message', "{$membership->role->label()} is gone from your account.");
    }

    /** The app is about to open a link. It hears whether the role changed for it. */
    public function openFor(Request $request, #[CurrentUser] User $user, RightRole $right): JsonResponse
    {
        $role = $right->openFor($user, $request->validate(['path' => ['required', 'string', 'max:300']])['path']);

        return response()->json(['changed' => $role !== null, 'message' => $role === null ? null : "Opened as {$role->label()}".($role->agencyName === null ? '' : ", {$role->agencyName}").'.']);
    }

    /** An owner cannot leave this way: someone must run the agency. */
    public function leave(Request $request, #[CurrentUser] User $user, Team $team): RedirectResponse
    {
        $input = $request->validate(['id' => ['required', 'integer'], 'last_day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:'.today()->addMonths(6)->toDateString()]]);
        $membership = Membership::query()->with(['user', 'agency'])->where('user_id', $user->id)->whereNotNull('agency_id')->where('role', '<>', Role::Agency->value)->where('status', '<>', 'ended')->whereKey((int) $input['id'])->firstOrFail();
        $day = isset($input['last_day']) ? CarbonImmutable::parse($input['last_day']) : null;
        $team->resign($membership, $day);
        $this->current->refresh();

        return redirect($day === null ? '/dashboard' : '/roles')->with('message', $day === null ? "You left {$membership->agency?->name}." : "Your last day is {$day->format('j F')}. We told the owner.");
    }

    public function switch(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $role = $this->current->switchTo($user, $request->validate(['id' => ['required', 'string', 'max:20']])['id']);

        return redirect($role->role === Role::Admin ? '/admin' : '/dashboard')->with('message', "You are now using {$role->label()}.");
    }
}
