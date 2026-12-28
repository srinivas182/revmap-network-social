<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Auth\Events\Login;

/** Which role opens after sign-in: the last one, or the highest one when SRE chose that. */
final readonly class FirstRole
{
    public const ORDER = 'admin,agency,agent,staff,property-manager,buyers-agent,community,advertiser,seller,socialiser,buyer';

    public function __construct(private Settings $settings) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || $this->settings->get('people.highest-first') !== true) {
            return;
        }

        $order = array_flip(array_map(trim(...), explode(',', (string) ($this->settings->get('people.role-order') ?? self::ORDER))));
        $first = Membership::query()->where(['user_id' => $user->id, 'status' => 'active'])->orderBy('id')->get()->sortBy(fn (Membership $one): int => $order[$one->role->value] ?? 99)->first();
        $first === null || $user->forceFill(['last_role' => (string) $first->id])->save();
    }
}
