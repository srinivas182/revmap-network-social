<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;

/** Which roles one person may hold together. SRE can change both rules in Settings. */
final readonly class RoleRules
{
    /** The three kinds of agent: listing agent, buyers agent and property manager. */
    public const AGENTS = [Role::Agent, Role::BuyersAgent, Role::PropertyManager];

    public function __construct(private Settings $settings) {}

    public function communityIsAlone(): bool
    {
        return $this->settings->get('people.community-alone') !== false;
    }

    /** The agency vouches for its agents. */
    public function throughAgency(): bool
    {
        return $this->settings->get('people.through-agency') !== false;
    }

    /** @return string|null why this person cannot add this role, or null when they can */
    public function against(User $user, Role $role): ?string
    {
        $held = Membership::query()->where('user_id', $user->id)->where('status', '<>', 'ended')->get()->map(fn (Membership $one): Role => $one->role)->all();
        $other = array_filter($held, fn (Role $one): bool => $one !== $role && in_array($one, self::AGENTS, true));

        return match (true) {
            in_array($role, $held, true) => null,
            $role === Role::Agency && ($works = $this->agencyOf($user->id, 0)) !== null => "You work for {$works}. Leave it first, under My roles. Then you can open your own agency. Your network stays with you.",
            $this->communityIsAlone() && in_array(Role::Community, $held, true) => 'A group has its own login, so this login keeps one role. Use another email for your own account.',
            $this->communityIsAlone() && $role === Role::Community && $held !== [] => 'A group has its own login. Sign out, press Join Now and use the email of the group.',
            $this->settings->get('people.one-agent-type') !== false && $other !== [] && in_array($role, self::AGENTS, true) => 'You are '.reset($other)->label().' already. One person has one kind of agent. Ask SRE if you need to change it.',
            default => null,
        };
    }

    /** @return string|null the agency this person works for already, when a second one is not allowed */
    public function agencyOf(int $userId, int $except): ?string
    {
        return $this->settings->get('people.one-agency') === false ? null : Membership::query()->with('agency')->where('user_id', $userId)->whereIn('role', array_column(self::AGENTS, 'value'))->whereNotNull('agency_id')->where('agency_id', '<>', $except)->where('status', '<>', 'ended')->first()?->agency?->name;
    }
}
