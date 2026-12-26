<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Modules\Menu;
use App\Platform\Modules\MenuItem;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Today;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use Illuminate\Support\Str;

/** What every role can ask: open a page, my numbers, what waits, and what this assistant can do. */
final readonly class OfficeSkills implements ProvidesSkills
{
    public function __construct(private Menu $menu, private Today $today) {}

    public function skills(Asker $asker): array
    {
        return $asker->user === null || $asker->role === null ? [] : [
            new Skill('office.page', 'Say where a page of the back office is. "Where are my campaigns?"', ['page' => 'one of: '.implode(', ', array_map(fn (MenuItem $one): string => $one->label, $this->menu->of($asker->user, $asker->role)))], false),
            new Skill('office.thanks', 'Answer a thank you', [], false),
            new Skill('office.numbers', 'Show their main numbers now. "How am I doing?"', [], false),
            new Skill('office.waits', 'Show everything that they should do next. "What do I do today?"', [], false),
            new Skill('office.never', 'Delete or remove something', [], false),
            new Skill('office.can', 'Say what this assistant can do', [], false),
        ];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        $text = trim($words, " \t?!.");

        if ($this->skills($asker) === []) {
            return null;
        }

        if (preg_match('/^(?:please )?(?:open|go to|take me to|show me|show|where (?:is|are|do i find|can i find)|find)(?: the| my)? (.{3,40}?)(?: page| menu)?$/iu', $text, $part) === 1 && $this->page($part[1], $asker) !== null) {
            return new Wish('office.page', ['page' => $part[1]]);
        }

        return match (true) {
            preg_match('/^(thanks?|thank you|great|perfect|ok|okay|cool|good)( you| a lot| so much)?$/i', $text) === 1 => new Wish('office.thanks'),
            preg_match('/^(help|hi|hello|hey|what can (you|i) (do|ask)( here| for me)?|what do you do|who are you)$/iu', $text) === 1 => new Wish('office.can'),
            preg_match('/\b(my numbers|how am i doing|my results|how (are|is) (we|things|my team|the team|our team|business) (doing|going))\b/i', $text) === 1 => new Wish('office.numbers'),
            preg_match('/\b(what|anything) (should|do|must|can) i do\b|\b(what is|what.s|whats) (next|on today|waiting)\b|\bmy (day|jobs)\b/i', $text) === 1 => new Wish('office.waits'),
            default => null,
        };
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        [$user, $role] = [$asker->user, $asker->role];
        $user !== null && $role !== null || throw new NotClear('Please sign in first.');

        if ($skill === 'office.never') {
            return new Found('I never delete or cancel anything. You do that yourself on its own page, where you see all of it. I can take you there: say "open", and the name of the page.', 90);
        }

        if ($skill === 'office.thanks') {
            return new Found('You are welcome. What is next?', 90);
        }

        if ($skill === 'office.can') {
            return new Found('Ask about your work, or tell me what to do. I show you first what I will do, and you press the button.', 90, points: $this->ideas($asker));
        }

        if ($skill === 'office.page') {
            $page = $this->page($said['page'] ?? '', $asker) ?? throw new NotClear('I do not know this page. Open the menu to see all of them.');

            return new Found("Here is {$page->label}.", 90, steps: [['kind' => 'link', 'label' => "Open {$page->label}", 'href' => $page->href]]);
        }

        ['kpis' => $kpis, 'tasks' => $tasks] = $this->today->of($user, $role);

        if ($skill === 'office.numbers') {
            return new Found($kpis === [] ? 'There are no numbers for you yet.' : 'Here are your numbers now.', 90, points: array_map(fn (Kpi $one): string => "{$one->label}: {$one->value}. {$one->note}", array_slice($kpis, 0, 8)));
        }

        return $tasks === [] ? new Found('Nothing is waiting for you now.', 90)
            : new Found(count($tasks) === 1 ? 'One thing waits for you.' : 'Start with the first one.', 90, items: array_map(fn ($one): array => ['title' => $one->title, 'detail' => $one->detail, 'action' => $one->action, 'href' => $one->href], array_slice($tasks, 0, 6)));
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        throw new NotClear('I can only show this.');
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        throw new NotClear('I can only show this.');
    }

    /** @return list<string> what this person can type, in the words of their own work */
    public function ideas(Asker $asker): array
    {
        $hrefs = array_map(fn (MenuItem $one): string => $one->href, $asker->user === null ? [] : $this->menu->of($asker->user, $asker->role));
        $all = ['/tasks' => ['What tasks are due today?', 'Remind me to call Mia tomorrow at 3pm'], '/leads' => ['Which leads wait for me?', 'Add a note to Ben: wants a garden', 'Move Ben to Offer'], '/inspections' => ['Which inspections do I have tomorrow?'], '/listings' => ['Show my active listings'], '/my-visits' => ['When is my next visit?'], '/admin/work' => ['What waits for a decision?'], '/workflows' => ['When a new lead waits two hours, remind me'], '/messages' => ['Do I have new messages?'], '/wallet' => ['How much did I earn?']];
        in_array('/leads', $hrefs, true) || $all['/workflows'] = ['Which workflows do I have?'];
        $found = [];

        foreach ($all as $href => $words) {
            in_array($href, $hrefs, true) && $found = [...$found, ...$words];
        }

        return array_slice($found, 0, 8);
    }

    /** @return list<array{kind: string, label: string, href: string}> pages that the question names, for when there is no other answer */
    public function near(string $question, Asker $asker): array
    {
        $words = Str::lower($question);
        // Things that people look for and that live on a page with another name.
        $live = ['/profile' => 'signature|photo|my page|bio|languages', '/account/security' => 'password|passkey|sign in|two step|phone number', '/team' => 'colleague|staff|invite an? (agent|team)|member', '/crm' => 'crm|feed|rea|domain|connect|import', '/messages' => 'chat|inbox|reply', '/billing' => 'invoice|card|receipt|pay', '/wallet' => 'payout|bank|earn', '/listings' => 'home|property|listing', '/leads' => 'buyer|enquir', '/ai-credits' => 'credits?', '/video' => 'zoom|google meet|video'];
        $found = [];

        foreach ($asker->user === null ? [] : $this->menu->of($asker->user, $asker->role) as $one) {
            $name = Str::singular(trim((string) preg_replace('/\b(my|the)\b/', '', Str::lower($one->label))));
            $fits = (mb_strlen($name) > 3 && preg_match('/\b'.preg_quote($name, '/').'/', $words) === 1) || (isset($live[$one->href]) && preg_match("/\\b({$live[$one->href]})/", $words) === 1);
            $fits && $found[] = ['kind' => 'link', 'label' => "Open {$one->label}", 'href' => $one->href];
        }

        return array_slice($found, 0, 2);
    }

    private function page(string $words, Asker $asker): ?MenuItem
    {
        $words = Str::lower(trim((string) preg_replace('/\b(page|the|my)\b/i', '', $words)));
        $clean = fn (MenuItem $one): string => trim((string) preg_replace('/\b(my|the)\b/', '', Str::lower($one->label)));
        $pages = $asker->user === null || $words === '' ? [] : $this->menu->of($asker->user, $asker->role);

        return array_find($pages, fn (MenuItem $one): bool => $clean($one) === $words) ?? array_find($pages, fn (MenuItem $one): bool => mb_strlen($words) >= 4 && (str_starts_with($clean($one), $words) || Str::singular($clean($one)) === Str::singular($words)));
    }
}
