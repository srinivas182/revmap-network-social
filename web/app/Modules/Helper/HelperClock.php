<?php

declare(strict_types=1);

namespace App\Modules\Helper;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Features\Features;
use App\Platform\Helper\Sign;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\RoleSource;
use App\Platform\Settings\Settings;
use Illuminate\Console\Command;

/** Monday: one short note for the owner of each agency. Each day: people at SRE hear of something unusual, once. */
final class HelperClock extends Command
{
    protected $signature = 'helper:clock';

    protected $description = 'Tell agency owners and SRE what the helper noticed';

    public function handle(Features $features, Settings $settings, AgencyDirectory $agencies, RoleSource $roles, Signs $signs, Notifier $notifier): int
    {
        if (! $features->enabled('module.helper') || ! $settings->get('helper.tell')) {
            return self::SUCCESS;
        }

        foreach (User::query()->where('is_staff', true)->whereNull('suspended_at')->get() as $user) {
            $role = collect($roles->all($user))->first(fn (RoleContext $one): bool => $one->role === Role::Admin);

            foreach ($role === null ? [] : $signs->of($user, $role) as $sign) {
                $sign->priority === 1 && $signs->tell($user, $sign->key) && $notifier->tell($user, new Alert(AlertKind::Work, "helper.{$sign->key}", $sign->title, $sign->words, $sign->href));
            }
        }

        foreach (now('Australia/Melbourne')->isMonday() ? array_keys($agencies->approved()) : [] as $agency) {
            $owner = $agencies->owner($agency);
            $user = $owner === null ? null : User::query()->whereKey($owner)->first();
            $role = $user === null ? null : collect($roles->all($user))->first(fn (RoleContext $one): bool => $one->role === Role::Agency && $one->agencyId === $agency);
            $all = $user === null || $role === null || ! $features->enabled('module.helper', $user) ? [] : $signs->of($user, $role);

            if ($user !== null && $all !== []) {
                $notifier->tell($user, new Alert(AlertKind::Team, 'helper.week.'.today()->toDateString().".{$agency}", count($all) === 1 ? 'One thing to look at this week' : count($all).' things to look at this week', mb_substr(implode('. ', array_map(fn (Sign $one): string => $one->title, array_slice($all, 0, 3))).'.', 0, 200), '/helper'));
            }
        }

        return self::SUCCESS;
    }
}
