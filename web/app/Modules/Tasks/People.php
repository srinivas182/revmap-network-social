<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\Faces;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;

/** To whom someone may give a task. Never to a stranger: only their own team, their own sellers and buyers, or the team of SRE. */
final readonly class People
{
    public function __construct(private CurrentRole $current, private AgencyDirectory $directory, private LeadFacts $leads, private HomeLists $lists, private HomeOwners $owners, private Faces $faces, private Features $features) {}

    /** The agency whose tasks this person sees and gives, when they run it or were allowed to. */
    public function runs(): ?int
    {
        $role = $this->current->get();

        return $role !== null && $role->agencyId !== null && $role->status === 'active' && in_array($role->role, [Role::Agency, Role::Staff], true) && $role->can(Permission::Team) ? $role->agencyId : null;
    }

    public function isStaff(User $user): bool
    {
        return $user->is_staff && $this->current->get()?->role === Role::Admin;
    }

    /** @return array{team: array<int, string>, staff: array<int, string>, clients: array<int, array{name: string, about: string}>} */
    public function of(User $user): array
    {
        $agency = $this->runs();
        $team = $agency === null ? [] : $this->directory->everyone($agency);
        $staff = $this->isStaff($user) ? User::query()->where('is_staff', true)->whereNull('suspended_at')->orderBy('name')->pluck('name', 'id')->map(fn (mixed $name): string => (string) $name)->all() : [];
        unset($team[$user->id], $staff[$user->id]);

        return ['team' => $team, 'staff' => $staff, 'clients' => array_diff_key($this->clients($user), $team, [$user->id => true])];
    }

    /** @return array{kind: string, agency: int|null}|null how this person belongs to the other one; null when they may not give them anything */
    public function link(User $user, int $to): ?array
    {
        if ($to === $user->id) {
            return ['kind' => 'own', 'agency' => null];
        }

        $people = $this->of($user);

        return match (true) {
            isset($people['staff'][$to]) => ['kind' => 'staff', 'agency' => null],
            isset($people['team'][$to]) => ['kind' => 'team', 'agency' => $this->runs()],
            isset($people['clients'][$to]) => ['kind' => 'client', 'agency' => $this->current->get()?->agencyId],
            default => null,
        };
    }

    /** @return array<int, array{name: string, about: string}> sellers of their homes, and people with an open lead */
    private function clients(User $user): array
    {
        $role = $this->current->get();

        if ($role === null || $role->status !== 'active' || ! in_array($role->role, [Role::Agent, Role::Agency, Role::PropertyManager, Role::BuyersAgent], true)) {
            return [];
        }

        $found = $this->features->enabled('leads.on', $user) ? $this->leads->clients($user->id) : [];

        if ($this->features->enabled('module.sellers', $user)) {
            $sellers = [];

            foreach ($this->lists->of('agent', $user->id, ['buy', 'rent'], 80) as $home) {
                foreach ($this->owners->of((int) $home['id']) as $owner) {
                    $sellers[$owner] = 'Seller of '.$home['address'];
                }
            }

            $faces = $this->faces->of(array_keys($sellers));

            foreach ($sellers as $id => $about) {
                isset($faces[$id]) && $found[$id] = ['name' => $faces[$id]['name'], 'about' => $about];
            }
        }

        return $found;
    }
}
