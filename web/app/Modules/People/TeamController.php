<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class TeamController
{
    public function __construct(private readonly Team $team, private readonly CurrentRole $current, private readonly AgencyDirectory $directory) {}

    public function index(AgencyListings $homes, LeadFacts $leads): Response
    {
        $agency = $this->agency();
        [$held, $asked] = [$homes->held($agency), $leads->held($agency)];
        $people = Membership::query()->with('user')->where('agency_id', $agency)->where('status', '<>', 'ended')->orderBy('id')->get();

        return Inertia::render('people/team', [
            'people' => $people->map(fn (Membership $one): array => [
                'id' => $one->id, 'name' => $one->user->name, 'email' => $one->user->email, 'role' => $one->role->label(), 'owner' => $one->role === Role::Agency,
                'status' => $one->status, 'permissions' => $one->permissions, 'seenAt' => $one->user->last_seen_at?->toIso8601String(), 'licenceEnds' => $one->licence_expires_on?->toDateString(),
                'userId' => $one->user_id, 'office' => $one->office_id, 'pays' => $one->pays, 'mayPay' => $one->role !== Role::Staff, 'homes' => $held[$one->user_id] ?? 0, 'leads' => $asked[$one->user_id] ?? 0, 'leavesOn' => $one->leaves_on?->toDateString(), 'heir' => $one->heir_id,
            ]),
            'offices' => Office::query()->where('agency_id', $agency)->orderBy('name')->get(['id', 'name', 'address']), 'heirs' => $this->directory->team($agency),
            'invitations' => Invitation::query()->where('agency_id', $agency)->whereNull('accepted_at')->whereNull('ended_at')->where('expires_at', '>', now())->latest('id')->get()->map(fn (Invitation $one): array => [
                'id' => $one->id, 'email' => $one->email, 'role' => $one->role->label(), 'ends' => $one->expires_at->toIso8601String(),
            ]),
            'asked' => AgencyRequest::query()->with('membership.user')->where(['agency_id' => $agency, 'status' => 'waiting'])->orderBy('id')->get()->map(fn (AgencyRequest $one): array => ['id' => $one->id, 'name' => $one->membership->user->name, 'email' => $one->membership->user->email, 'role' => $one->membership->role->label(), 'approved' => $one->membership->status === 'active', 'vouches' => app(RoleRules::class)->throughAgency(), 'licence' => ($check = $one->membership->checks()->whereIn('status', ['waiting', 'approved'])->latest('id')->first()) === null ? null : ["{$check->licence_number}, {$check->licence_state}", $check->licence_expires_on?->format('j F Y')], 'abn' => $check?->abn, 'links' => $check === null ? [] : AgentLinks::of($check), 'keeper' => AgentLinks::REGISTERS[$check?->licence_state] ?? null]),
            'permissions' => array_map(fn (Permission $one): array => ['key' => $one->value, 'label' => $one->label()], Permission::cases()),
            'kits' => Kit::forAgency($agency), 'mine' => $this->current->get()?->permissions,
        ]);
    }

    public function invite(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $input = $request->validate(['emails' => ['required', 'array', 'min:1', 'max:20'], 'emails.*' => ['required', 'email:rfc,filter', 'max:255'], 'role' => ['required', Rule::in(['agent', 'staff', 'property-manager'])], ...$this->rules()], ['emails.*.email' => 'Check this email: :input', 'emails.required' => 'Type an email.']);
        $emails = array_values(array_unique(array_map(Str::lower(...), $input['emails'])));
        $here = User::query()->whereIn('email', $emails)->whereIn('id', Membership::query()->where('agency_id', $this->agency())->where('status', '<>', 'ended')->select('user_id'))->pluck('email')->all();

        if ($here !== []) {
            throw ValidationException::withMessages(['emails' => 'Already in your team: '.implode(', ', $here)]);
        }

        foreach ($emails as $email) {
            $this->team->invite($this->agency(), $user, $email, Role::from($input['role']), $input['permissions'], isset($input['office']) ? (int) $input['office'] : null, $input['pays'] ?? 'agency');
        }

        $busy = in_array($input['role'], array_column(RoleRules::AGENTS, 'value'), true)
            ? User::query()->whereIn('email', $emails)->get()->filter(fn (User $one): bool => app(RoleRules::class)->agencyOf($one->id, $this->agency()) !== null)->pluck('email')->all() : [];

        return back()->with('message', (count($emails) === 1 ? "We sent an invitation to {$emails[0]}." : 'We sent '.count($emails).' invitations.')
            .($busy === [] ? '' : ' '.implode(', ', $busy).' works for another agency now, and can say yes after leaving it.'));
    }

    /** Rights under a name, for the next person who does the same work. */
    /** Someone says that they work here. */
    public function answer(Request $request, #[CurrentUser] User $user, AgencyRequests $requests, int $id): RedirectResponse
    {
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $name = $requests->decide($this->agency(), $id, $yes, $user)->membership->user->name;

        return back()->with('message', $yes ? "{$name} is in your team now." : "We told {$name}.");
    }

    public function keepKit(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $input = $request->validate(['name' => ['required', 'string', 'max:40', Rule::unique('team_kits')->where('agency_id', $agency)], 'role' => ['required', Rule::in(['agent', 'staff', 'property-manager'])], ...Arr::only($this->rules(), ['permissions', 'permissions.*'])], ['name.unique' => 'You already have a role with this name.']);
        abort_if(Kit::query()->where('agency_id', $agency)->count() >= 20, 422, 'Twenty roles are the most. Delete one first.');
        Kit::query()->create(['agency_id' => $agency, 'name' => $input['name'], 'gives' => ['role' => $input['role'], 'rights' => $input['permissions']]]);

        return back()->with('message', "{$input['name']} is saved.");
    }

    public function dropKit(int $id): RedirectResponse
    {
        Kit::query()->where('agency_id', $this->agency())->findOrFail($id)->delete();

        return back()->with('message', 'Deleted. People who have it keep what they can do.');
    }

    public function allow(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate($this->rules());
        $this->team->allow($this->agency(), $id, $input['permissions'], isset($input['office']) ? (int) $input['office'] : null, $input['pays'] ?? 'agency');

        return back()->with('message', 'Saved.');
    }

    public function remove(Request $request, int $id): RedirectResponse
    {
        $agency = $this->agency();
        $person = Membership::query()->where('agency_id', $agency)->findOrFail($id)->user_id;
        $input = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:300'], 'heir' => ['nullable', 'integer', Rule::in(array_diff(array_keys($this->directory->team($agency)), [$person]))],
            'last_day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:'.today()->addMonths(6)->toDateString()],
        ], ['heir.in' => 'Choose someone else in your agency.']);
        $day = isset($input['last_day']) ? CarbonImmutable::parse($input['last_day']) : null;
        $this->team->remove($agency, $id, $input['reason'], isset($input['heir']) ? (int) $input['heir'] : null, $day);

        return back()->with('message', $day === null ? 'They no longer have access. Their homes and leads move in a moment.' : "They keep access until the end of {$day->format('j F')}.");
    }

    public function stay(int $id): RedirectResponse
    {
        $this->team->stay($this->agency(), $id);

        return back()->with('message', 'They stay.');
    }

    public function office(Request $request, ?int $id = null): RedirectResponse
    {
        $agency = $this->agency();
        $input = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('offices')->where('agency_id', $agency)->ignore($id)], 'address' => ['nullable', 'string', 'max:160']], ['name.unique' => 'You already have an office with this name.']);
        $this->team->office($agency, $id, ['name' => $input['name'], 'address' => $input['address'] ?? null]);

        return back()->with('message', 'Saved.');
    }

    public function closeOffice(int $id): RedirectResponse
    {
        $this->team->closeOffice($this->agency(), $id);

        return back()->with('message', 'The office is closed. Its people stay in your team.');
    }

    public function endInvitation(int $id): RedirectResponse
    {
        $this->team->endInvitation($this->agency(), $id);

        return back()->with('message', 'The invitation no longer works.');
    }

    /** @return array<string, list<mixed>> a person can only give what they hold themselves */
    private function rules(): array
    {
        $mine = $this->current->get()->permissions ?? array_column(Permission::cases(), 'value');

        return ['office' => ['nullable', 'integer', Rule::exists('offices', 'id')->where('agency_id', $this->agency())], 'pays' => ['nullable', Rule::in(['agency', 'own'])], 'permissions' => ['present', 'array'], 'permissions.*' => ['string', 'distinct', Rule::in($mine)]];
    }

    private function agency(): int
    {
        return $this->current->get()->agencyId ?? abort(404);
    }
}
