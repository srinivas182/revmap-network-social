<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Roles\Role;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use App\Platform\Work\WorkItem;

/** "What waits for a decision?" Only the parts that this person at SRE may open. A decision is made on its own page. */
final readonly class DeskSkills implements ProvidesSkills
{
    public function __construct(private WorkList $list) {}

    public function skills(Asker $asker): array
    {
        return $asker->user !== null && $asker->role?->role === Role::Admin ? [new Skill('desk.look', 'Show what waits for SRE to decide or answer. "What waits for a decision?"', ['late' => 'yes, only if they ask for what is late'], false)] : [];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        return $this->skills($asker) !== [] && preg_match('/\b(to decide|decisions?|approvals?|approve|waits? for (me|us|sre)|waiting|what (should|must|do) i do|what.s (waiting|late))\b/i', $words) === 1 && preg_match('/\b(how (do|can|to)|task|workflow|leads?|messages?)\b/i', $words) === 0 ? new Wish('desk.look', ['late' => preg_match('/\blate\b/i', $words) === 1 ? 'yes' : '']) : null;
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $items = array_values(array_filter($this->list->items(), fn (WorkItem $one): bool => $asker->role?->can($one->area) === true && (($said['late'] ?? '') !== 'yes' || $one->since->addHours($one->hours)->isPast())));
        usort($items, fn (WorkItem $a, WorkItem $b): int => $a->since->addHours($a->hours) <=> $b->since->addHours($b->hours));
        $total = count($items);
        $late = count(array_filter($items, fn (WorkItem $one): bool => $one->since->addHours($one->hours)->isPast()));

        return new Found($total === 0 ? 'Nothing waits for a decision.' : ($total === 1 ? '1 thing waits' : "{$total} things wait").' for SRE'.($late > 0 ? ", {$late} late" : '').'.', 90, items: array_map(fn (WorkItem $one): array => ['title' => $one->title, 'detail' => "{$one->kind}. {$one->detail}", 'action' => 'Open', 'href' => $one->href], array_slice($items, 0, 6)), steps: [['kind' => 'link', 'label' => 'Open To decide', 'href' => '/admin/work']]);
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        throw new NotClear('I can only show this.');
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        throw new NotClear('I can only show this.');
    }
}
