<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class TeamController
{
    public function __construct(private readonly Team $team, private readonly CurrentRole $current) {}

    public function index(): Response
    {
        $agency = $this->agency();
        $people = Membership::query()->with('user')->where('agency_id', $agency)->where('status', '<>', 'ended')->orderBy('id')->get();

        return Inertia::render('people/team', [
            'people' => $people->map(fn (Membership $one): array => [
                'id' => $one->id, 'name' => $one->user->name, 'email' => $one->user->email, 'role' => $one->role->label(), 'owner' => $one->role === Role::Agency,
                'status' => $one->status, 'permissions' => $one->permissions, 'seenAt' => $one->user->last_seen_at?->toIso8601String(), 'licenceEnds' => $one->licence_expires_on?->toDateString(),
            ]),
            'invitations' => Invitation::query()->where('agency_id', $agency)->whereNull('accepted_at')->whereNull('ended_at')->where('expires_at', '>', now())->latest('id')->get()->map(fn (Invitation $one): array => [
                'id' => $one->id, 'email' => $one->email, 'role' => $one->role->label(), 'ends' => $one->expires_at->toIso8601String(),
            ]),
            'permissions' => array_map(fn (Permission $one): array => ['key' => $one->value, 'label' => $one->label()], Permission::cases()),
            'usual' => ['agent' => array_column(Permission::usual(Role::Agent), 'value'), 'staff' => array_column(Permission::usual(Role::Staff), 'value')],
        ]);
    }

    public function invite(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'email:rfc', 'max:255'], 'role' => ['required', Rule::in(['agent', 'staff'])], ...$this->permissionRules()]);
        $this->team->invite($this->agency(), $user, Str::lower($input['email']), Role::from($input['role']), $input['permissions']);

        return back()->with('message', "We sent an invitation to {$input['email']}.");
    }

    public function allow(Request $request, int $id): RedirectResponse
    {
        $this->team->allow($this->agency(), $id, $request->validate($this->permissionRules())['permissions']);

        return back()->with('message', 'Saved.');
    }

    public function remove(Request $request, int $id): RedirectResponse
    {
        $this->team->remove($this->agency(), $id, $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason']);

        return back()->with('message', 'They no longer have access.');
    }

    public function endInvitation(int $id): RedirectResponse
    {
        $this->team->endInvitation($this->agency(), $id);

        return back()->with('message', 'The invitation no longer works.');
    }

    /** @return array<string, list<mixed>> a person can only give what they hold themselves */
    private function permissionRules(): array
    {
        $mine = $this->current->get()->permissions ?? array_column(Permission::cases(), 'value');

        return ['permissions' => ['present', 'array'], 'permissions.*' => ['string', 'distinct', Rule::in($mine)]];
    }

    private function agency(): int
    {
        return $this->current->get()->agencyId ?? abort(404);
    }
}
