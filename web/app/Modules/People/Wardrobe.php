<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Platform\Overview\Today;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

/** Every role of one person: what it does, what waits in it, and what it still needs. */
final readonly class Wardrobe
{
    public function __construct(private CurrentRole $current, private AccountGuard $guard, private Today $today, private RoleRules $rules) {}

    /** @return list<array{id: string, key: string, label: string, agency: string|null, purpose: string, can: list<string>, status: string, isOpen: bool, isNow: bool, waiting: int, first: string|null, needs: list<array{title: string, state: string}>, href: string|null, mayDrop: bool}> */
    public function mine(User $user): array
    {
        $now = $this->current->get();
        $isStrong = $this->guard->hasStrongSignIn($user);

        $all = $this->current->all($user);
        // The one in use is first, then the ones that are open.
        usort($all, fn (RoleContext $a, RoleContext $b): int => [$a->id !== $now?->id, ! $a->approved] <=> [$b->id !== $now?->id, ! $b->approved]);

        return array_map(function (RoleContext $one) use ($user, $now, $isStrong): array {
            $tasks = $one->role === Role::Admin || ! $one->approved ? [] : $this->current->as($one, fn (): array => $this->today->of($user, $one)['tasks']);

            return [
                'id' => $one->id, 'key' => $one->role->value, 'label' => $one->label(), 'agency' => $one->agencyName, 'purpose' => $one->role->purpose(), 'can' => $one->role->can(),
                'status' => $one->status, 'isOpen' => $one->approved, 'isNow' => $one->id === $now?->id, 'waiting' => count($tasks), 'first' => $tasks[0]->title ?? null,
                'needs' => $this->needs($one, $isStrong), 'href' => $one->role->needsAbn() && ! $one->isStopped() ? "/checks/{$one->id}" : null, 'mayDrop' => self::mayDrop($one),
            ];
        }, $all);
    }

    /** @return list<array{key: string, label: string, purpose: string, checked: bool}> roles this person can add */
    public function open(User $user): array
    {
        return array_values(array_map($this->choice(...), array_filter(Role::open(), fn (Role $role): bool => ! in_array($role, $this->held($user), true) && $this->rules->against($user, $role) === null)));
    }

    /** @return list<array{key: string, label: string, purpose: string, checked: bool}> the two that fit someone in this role best */
    public function next(User $user, Role $role): array
    {
        return array_slice(array_values(array_map($this->choice(...), array_filter($role->next(), fn (Role $one): bool => ! in_array($one, $this->held($user), true) && $this->rules->against($user, $one) === null))), 0, 2);
    }

    /** A role that never opened leaves nothing behind. */
    public static function mayDrop(RoleContext $one): bool
    {
        return $one->agencyId === null && ! $one->wasApproved && in_array($one->status, ['todo', 'more', 'refused'], true);
    }

    /** @return list<array{title: string, state: string}> */
    private function needs(RoleContext $one, bool $isStrong): array
    {
        if ($one->isStopped()) {
            return [];
        }

        $state = match (true) {
            $one->approved => 'done',
            $one->status === 'waiting' => 'waiting',
            default => 'todo',
        };
        $needs = [];

        if ($one->role->needsAbn()) {
            $needs[] = ['title' => 'Your ABN', 'state' => $one->status === 'paused' ? 'done' : $state];
        }

        if ($one->role->needsLicence()) {
            $needs[] = ['title' => $one->status === 'paused' ? 'Your new licence' : 'Your licence', 'state' => $state];
        }

        if ($one->role === Role::Community) {
            $needs[] = ['title' => 'Proof that you may speak for the group', 'state' => $state];
        }

        if ($one->role->needsTwoSteps()) {
            $needs[] = ['title' => 'A safer way to sign in', 'state' => $isStrong ? 'done' : 'todo'];
        }

        return $needs;
    }

    /** @return list<Role> */
    private function held(User $user): array
    {
        return array_map(fn (RoleContext $one): Role => $one->role, $this->current->all($user));
    }

    /** @return array{key: string, label: string, purpose: string, checked: bool} */
    private function choice(Role $role): array
    {
        return ['key' => $role->value, 'label' => $role->label(), 'purpose' => $role->purpose(), 'checked' => $role->needsAbn()];
    }
}
