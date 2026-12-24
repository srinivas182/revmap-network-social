<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Login As, and adding another role to the same account. */
final class RolesController
{
    public function __construct(private readonly People $people, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $held = array_map(fn (RoleContext $one): string => $one->role->value, $this->current->all($user));

        return Inertia::render('people/roles', [
            'agencies' => Membership::query()->with('agency')->where('user_id', $user->id)->whereNotNull('agency_id')->where('role', '<>', Role::Agency->value)->where('status', '<>', 'ended')->get()->map(fn (Membership $one): array => ['id' => $one->id, 'agency' => $one->agency?->name, 'role' => $one->role->label(), 'leavesOn' => $one->leaves_on?->toDateString()]),
            'open' => array_values(array_map(
                fn (Role $role): array => ['key' => $role->value, 'label' => $role->label(), 'purpose' => $role->purpose(), 'checked' => $role->needsAbn()],
                array_filter(Role::open(), fn (Role $role): bool => ! in_array($role->value, $held, true)),
            )),
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $role = Role::from($request->validate(['role' => ['required', Rule::in(array_column(Role::open(), 'value'))]])['role']);
        $membership = $this->people->add($user, $role);
        $this->current->refresh();
        $this->current->switchTo($user, (string) $membership->id);

        return redirect($membership->status === 'active' ? '/dashboard' : "/checks/{$membership->id}")->with('message', "You are now using {$role->label()}.");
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
