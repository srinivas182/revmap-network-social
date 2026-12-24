<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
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

    public function switch(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $role = $this->current->switchTo($user, $request->validate(['id' => ['required', 'string', 'max:20']])['id']);

        return redirect($role->role === Role::Admin ? '/admin' : '/dashboard')->with('message', "You are now using {$role->label()}.");
    }
}
