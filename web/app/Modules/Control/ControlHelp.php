<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Models\User;
use App\Platform\Helper\Made;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Topic;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Work\WorkItem;
use Illuminate\Support\Collection;

/** For SRE: the day in a few lines. */
final readonly class ControlHelp implements ProvidesHelp
{
    public function __construct(private WorkList $work) {}

    public function signs(User $user, RoleContext $role): array
    {
        return [];
    }

    public function topics(User $user, RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new Topic('desk.summary', 'Sum up what waits for us', 'All parts you may open, the late ones first', fn (): Made => $this->summary($role))] : [];
    }

    private function summary(RoleContext $role): Made
    {
        $items = array_filter($this->work->items(), fn (WorkItem $one): bool => $role->can($one->area));
        $isLate = fn (WorkItem $one): bool => $one->since->addHours($one->hours)->isPast();
        $late = array_filter($items, $isLate);
        $lines = [$items === [] ? 'Nothing waits for you.' : count($items).' things wait, and '.count($late).' are late.'];

        foreach (collect($items)->groupBy(fn (WorkItem $one): string => $one->kind)->sortByDesc(fn (Collection $some): int => $some->filter($isLate)->count() * 1000 + $some->count())->take(8) as $kind => $some) {
            // Only the kind and the numbers. Names stay on the page.
            $lines[] = "- {$kind}: {$some->count()} waiting, {$some->filter($isLate)->count()} late, the oldest since {$some->min('since')?->setTimezone('Australia/Melbourne')->format('j F')}";
        }

        return new Made(implode("\n", $lines), $items === [] ? null : 'Write a short start of the day for a small support team: what to do first and why, then the rest. At most five short lines.', words: 110, links: [['label' => 'Open the list', 'href' => '/admin/work']]);
    }
}
