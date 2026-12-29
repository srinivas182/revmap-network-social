<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Access\Contracts\TeamProtection;
use App\Platform\Roles\StaffArea;
use App\Platform\Work\SecondPerson;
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
    public function __construct(private readonly SecondPerson $second) {}

    public function index(#[CurrentUser] User $by, TeamProtection $protection): Response
    {
        return Inertia::render('people/staff', [
            'people' => User::query()->where('is_staff', true)->orderBy('id')->get()->map(fn (User $user): array => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'areas' => $user->staff_areas, 'seenAt' => $user->last_seen_at?->toIso8601String(), 'you' => $user->id === $by->id,
            ]),
            'strong' => count(array_filter($protection->team(), fn (array $one): bool => $one['strong'])),
            'areas' => array_map(fn (StaffArea $area): array => ['key' => $area->value, 'label' => $area->label()], StaffArea::cases()),
            'mayGive' => $by->staff_areas, 'kits' => Kit::forStaff(),
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $by, StaffDesk $desk): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'email:rfc,filter', 'max:255'], 'name' => ['required', 'string', 'max:80'], ...$this->rules($by)]);
        $email = Str::lower($input['email']);
        abort_if(User::query()->where(['email' => $email, 'is_staff' => true])->exists(), 422, 'They are already in the SRE team.');

        return $this->go($desk, $by, ['do' => 'add', 'email' => $email, 'name' => $input['name'], 'areas' => $input['areas']], "Give {$input['name']} access to Admin", "{$email}. ".self::words($input['areas']), $input['reason']);
    }

    public function update(Request $request, #[CurrentUser] User $by, StaffDesk $desk, User $user): RedirectResponse
    {
        $this->mayChange($by, $user);
        $input = $request->validate($this->rules($by));

        return $this->go($desk, $by, ['do' => 'change', 'user' => $user->id, 'areas' => $input['areas']], "Change what {$user->name} may open", 'Now: '.self::words($user->staff_areas).' New: '.self::words($input['areas']), $input['reason']);
    }

    public function keepKit(Request $request, #[CurrentUser] User $by): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:40', Rule::unique('team_kits')->whereNull('agency_id')], 'areas' => ['required', 'array', 'min:1'], 'areas.*' => ['string', 'distinct', Rule::in($by->staff_areas ?? array_column(StaffArea::cases(), 'value'))]], ['name.unique' => 'There is a role with this name.']);
        Kit::query()->create(['name' => $input['name'], 'gives' => ['rights' => array_values($input['areas'])]]);

        return back()->with('message', "{$input['name']} is saved.");
    }

    public function dropKit(int $id): RedirectResponse
    {
        Kit::query()->whereNull('agency_id')->findOrFail($id)->delete();

        return back()->with('message', 'Deleted. People who have it keep what they may open.');
    }

    /** Taking access away never waits. It can be urgent. */
    public function destroy(Request $request, #[CurrentUser] User $by, StaffDesk $desk, User $user): RedirectResponse
    {
        $this->mayChange($by, $user);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason'];

        return back()->with('message', $desk->apply(['do' => 'remove', 'user' => $user->id, 'reason' => $reason], $by));
    }

    /** @param array<string, mixed> $data */
    private function go(StaffDesk $desk, User $by, array $data, string $title, string $detail, string $reason): RedirectResponse
    {
        $data['reason'] = $reason;

        if ($this->second->isNeeded($by, StaffArea::Team)) {
            $this->second->ask($by, StaffArea::Team, 'people.staff', $data, $title, Str::limit($detail, 390), $reason);

            return back()->with('message', 'Another person must agree. It is in their list.');
        }

        return back()->with('message', $desk->apply($data, $by));
    }

    /** @param list<string>|null $areas */
    private static function words(?array $areas): string
    {
        return $areas === null ? 'Everything.' : implode(', ', array_map(fn (string $one): string => StaffArea::from($one)->label(), $areas)).'.';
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
