<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Work\SensitiveChange;

/** Gives, changes and takes away access to Admin. */
final class StaffDesk implements SensitiveChange
{
    public function __construct(private readonly Messenger $messenger, private readonly Audit $audit, private readonly AccountGuard $guard) {}

    public function apply(array $data, User $asker): string
    {
        $areas = $data['areas'] ?? null;
        $given = $asker->refresh()->staff_areas;

        // Nobody can give more than they hold themselves, also when their own access changed since they asked.
        if ($data['do'] !== 'remove' && $given !== null && ($areas === null || array_diff((array) $areas, $given) !== [])) {
            abort(409, "{$asker->name} may not give this access any more.");
        }

        if ($data['do'] === 'add') {
            $user = User::query()->firstOrNew(['email' => $data['email']], ['name' => $data['name']]);
            abort_if($user->is_staff, 409, 'They are already in the SRE team.');
            $user->forceFill(['is_staff' => true, 'staff_areas' => $areas, 'email_verified_at' => $user->email_verified_at])->save();
            $this->audit->record('staff.added', 'user:'.$user->id, after: ['areas' => $areas ?? 'all'], reason: $data['reason']);
            $this->messenger->email($user->email, new Letter('You can now use SRE Admin', 'Welcome to the SRE team', $user->firstName(), ["{$asker->name} gave you access to Social Real Estate Admin. Sign in with this email and we will send you a code."], button: 'Sign in', link: url('/login'), key: 'people.staff'));

            return "{$user->name} was added.";
        }

        $user = User::query()->whereKey($data['user'])->where('is_staff', true)->first() ?? abort(409, 'This person is not in the SRE team any more.');
        $before = $user->staff_areas;

        if ($data['do'] === 'remove') {
            $user->forceFill(['is_staff' => false, 'staff_areas' => null])->save();
            $this->guard->signOutEverywhere($user);
            $this->audit->record('staff.removed', 'user:'.$user->id, reason: $data['reason']);

            return "{$user->name} no longer has Admin access.";
        }

        $user->forceFill(['staff_areas' => $areas])->save();
        $this->audit->record('staff.areas-changed', 'user:'.$user->id, ['areas' => $before ?? 'all'], ['areas' => $areas ?? 'all'], $data['reason']);

        return "The access of {$user->name} is changed.";
    }
}
