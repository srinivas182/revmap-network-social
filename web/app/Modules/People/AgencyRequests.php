<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The other way round from an invitation: the agent asks, and the owner of the agency decides. */
final readonly class AgencyRequests
{
    public const ROLES = [Role::Agent, Role::PropertyManager];

    public function __construct(private People $people, private AgencyDirectory $directory, private Notifier $notifier, private Audit $audit, private RoleRules $rules) {}

    /** @return list<array{id: int, name: string, place: string}> agencies that SRE approved */
    public function find(string $words, ?int $userId = null): array
    {
        $words = trim($words);

        // An agency where this person works already is not offered again.
        $mine = $userId === null ? [] : Membership::query()->where('user_id', $userId)->whereNotNull('agency_id')->where('status', '<>', 'ended')->pluck('agency_id')->all();

        return mb_strlen($words) < 2 ? [] : array_values(Agency::query()->whereLike('name', '%'.addcslashes($words, '%_\\').'%')->whereKeyNot($mine)->whereHas('memberships', fn ($one) => $one->where(['role' => Role::Agency->value, 'status' => 'active']))
            ->orderBy('name')->limit(8)->get()->map(fn (Agency $one): array => ['id' => $one->id, 'name' => $one->name, 'place' => $this->place($one)])->all());
    }

    /** Two agencies can have one name. Where they are, or the end of the ABN, tells them apart. */
    private function place(Agency $agency): string
    {
        $address = trim((string) AgencyProfile::query()->whereKey($agency->id)->value('address'));

        return $address !== '' ? $address : ($agency->abn === null ? "agency {$agency->id}" : 'ABN ends in '.substr($agency->abn, -4));
    }

    public function ask(Membership $membership, int $agencyId): AgencyRequest
    {
        abort_unless($membership->agency_id === null && in_array($membership->role, self::ROLES, true), 422, 'This role is in an agency already.');
        $owner = $this->directory->owner($agencyId) ?? abort(404);

        if (Membership::query()->where(['user_id' => $membership->user_id, 'agency_id' => $agencyId])->where('status', '<>', 'ended')->exists()) {
            throw ValidationException::withMessages(['agency' => 'You are in this agency already. Choose it under Login As.']);
        }

        if (($other = $this->rules->agencyOf($membership->user_id, $agencyId)) !== null) {
            throw ValidationException::withMessages(['agency' => "You work for {$other}. An agent works for one agency. Leave it first, under My roles."]);
        }

        $request = DB::transaction(function () use ($membership, $agencyId): AgencyRequest {
            AgencyRequest::query()->where(['membership_id' => $membership->id, 'status' => 'waiting'])->where('agency_id', '<>', $agencyId)->delete();
            $request = AgencyRequest::query()->firstOrCreate(['membership_id' => $membership->id, 'agency_id' => $agencyId, 'status' => 'waiting']);
            $request->wasRecentlyCreated && $this->audit->record('team.asked', "agency:{$agencyId}", after: ['role' => $membership->role->value]);

            return $request;
        });

        $user = User::query()->find($owner);
        $user === null || $this->notifier->tell($user, new Alert(AlertKind::Team, "team.asked.{$request->id}", "{$membership->user->name} says they work for you", 'Say yes or no in Team.', '/team'));

        return $request;
    }

    public function decide(int $agencyId, int $id, bool $yes, User $by): AgencyRequest
    {
        return DB::transaction(function () use ($agencyId, $id, $yes, $by): AgencyRequest {
            $request = AgencyRequest::query()->with(['membership.user', 'agency'])->where(['agency_id' => $agencyId, 'status' => 'waiting'])->lockForUpdate()->findOrFail($id);
            $request->update(['status' => $yes ? 'yes' : 'no', 'decided_by' => $by->id, 'decided_at' => now()]);
            $own = $request->membership;

            if ($yes) {
                $here = $this->people->bring($own->user, $own->role, $request->agency, array_column(Permission::usual($own->role), 'value'));
                $check = $here->checks()->where('status', 'waiting')->latest('id')->first();
                $check === null || app(Checks::class)->vouched($check, $by);
            }

            $this->audit->record($yes ? 'team.joined' : 'team.asked-no', "agency:{$agencyId}", after: ['role' => $own->role->value, 'person' => $own->user_id]);
            $this->notifier->tell($own->user, new Alert(AlertKind::Team, "team.answer.{$request->id}", $yes ? "You are in the team of {$request->agency->name}" : "{$request->agency->name} did not say yes", $yes ? 'Choose it under Login As.' : 'Please ask the owner, or choose another agency.', $yes ? '/roles' : "/checks/{$own->id}"));

            return $request;
        });
    }
}
