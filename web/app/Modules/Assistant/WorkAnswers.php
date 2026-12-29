<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Task;
use App\Platform\Overview\Today;
use App\Platform\Roles\Role;
use Illuminate\Support\Str;

/** "Who should I call first?" The same list as their first page, so the two never differ. It never goes to AI. */
final readonly class WorkAnswers implements ProvidesAnswers
{
    public function __construct(private Today $today) {}

    public function about(): string
    {
        return 'work';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        $text = Str::lower($question);
        $isWork = in_array($asker->role?->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::Advertiser], true);

        if (! $isWork || $asker->user === null || preg_match('/\b(cost|price|fee|find|show me homes)\b/', $text) === 1) {
            return null;
        }

        $jobs = preg_match('/\b(call first|who (should|do|can|must) i (call|write|answer|contact)|(what|anything) (should|do|must|can) i do|do (today|next|now|first)|my (day|jobs|tasks|leads)|to.?do( list)?|next step|follow up|waiting for me|best leads?|hot leads?)\b/', $text) === 1;
        $numbers = preg_match('/\b(how many|my numbers|how am i doing|how are my|my results)\b/', $text) === 1;

        if (! $jobs && ! $numbers) {
            return null;
        }

        ['kpis' => $kpis, 'tasks' => $tasks] = $this->today->of($asker->user, $asker->role);

        if ($numbers && ! $jobs) {
            return new Found('Here are your numbers now.', 70, points: array_map(fn (Kpi $one): string => "{$one->label}: {$one->value}. {$one->note}", array_slice($kpis, 0, 6)), steps: $asker->role->agencyId === null ? [] : [['kind' => 'link', 'label' => 'Open results', 'href' => '/results']]);
        }

        $people = preg_match('/\b(call|write|answer|contact|leads?|enquir(y|ies))\b/', $text) === 1 ? array_values(array_filter($tasks, fn (Task $one): bool => preg_match('#^/(leads|enquiries)#', $one->href) === 1)) : $tasks;

        return $people === [] ? new Found('Nothing is waiting for you now.', 70)
            : new Found(count($people) === 1 ? 'One thing waits for you.' : 'Start with the first one.', 70, items: array_map(fn (Task $one): array => ['title' => $one->title, 'detail' => $one->detail, 'action' => $one->action, 'href' => $one->href], array_slice($people, 0, 5)));
    }
}
