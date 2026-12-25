<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;

/** For the help desk of SRE: something that many people ask at once is often one thing that broke. */
final readonly class InboxHelp implements ProvidesHelp
{
    public function signs(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Admin || ! $role->can(StaffArea::Support)) {
            return [];
        }

        $rows = Thread::query()->toBase()->where('kind', 'support')->where('created_at', '>', now()->subDays(35))->selectRaw('topic, count(*) filter (where created_at > ?) as week, count(*) filter (where created_at <= ?) as before', [now()->subDays(7), now()->subDays(7)])->groupBy('topic')->get();
        $signs = [];

        foreach ($rows as $row) {
            $usual = (int) round($row->before / 4);
            $label = Topic::tryFrom((string) $row->topic)?->label() ?? 'One topic';
            $row->week >= 5 && $row->week >= 2 * max(1, $usual) && $signs[] = new Sign("inbox.rise.{$row->topic}.".now()->format('oW'), "Many people ask about: {$label}", 'Read three of them. When it is the same thing, mend that, and one help page can answer the rest.', [['Last 7 days', (string) $row->week], ['A usual week', (string) $usual]], '/admin/support', 'Read them', 'warn', 2);
        }

        return $signs;
    }

    public function topics(User $user, RoleContext $role): array
    {
        return [];
    }
}
