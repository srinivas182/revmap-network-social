<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Audit\Audit;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\Plan as Card;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** "Make a workflow: when a new lead waits two hours, remind me." The person reads every step before it works. */
final readonly class WorkflowSkills implements ProvidesSkills
{
    private const DAYS = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    public function __construct(private Drafter $drafter, private Plan $plan, private Triggers $triggers, private Audit $audit) {}

    public function skills(Asker $asker): array
    {
        return $this->role($asker) === null ? [] : [
            new Skill('workflows.look', 'Show their workflows, and which are on. "Which workflows do I have?"', [], false),
            new Skill('workflows.add', 'Make a workflow: something that must happen by itself again and again. "When a new lead waits 2 hours, remind me"', ['wish' => 'the whole wish in their own words']),
            new Skill('workflows.on', 'Switch a workflow on', ['name' => 'words from its name']),
            new Skill('workflows.off', 'Switch a workflow off or pause it', ['name' => 'words from its name']),
        ];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        $text = trim((string) preg_replace('/^(please|can you|could you|hey|ok)[ ,]+/i', '', trim($words)), " \t?!.");

        return match (true) {
            preg_match('/^(?:create|add|make|build|set up|start|new)(?: me)?(?: an?| the)?(?: new)? (?:workflow|automation)\b[\s:,-]*(?:that |which |to |for |so )?(.*)$/iu', $text, $part) === 1 => new Wish('workflows.add', ['wish' => $part[1]]),
            preg_match('/^(?:when(?:ever)?|every time|each time|if) .{8,}, ?.{4,}$/iu', $text) === 1 && ! str_ends_with(trim($words), '?') => new Wish('workflows.add', ['wish' => $text]),
            preg_match('/^(?:switch|turn) (on|off)(?: the)? (.{2,}?) (?:workflow|automation)$/iu', $text, $part) === 1 => new Wish('workflows.'.Str::lower($part[1]), ['name' => $part[2]]),
            preg_match('/^(?:switch|turn)(?: the)?(?: workflow)? (.{2,}?)(?: workflow)? (on|off)$/iu', $text, $part) === 1 && preg_match('/\bworkflow\b/i', $text) === 1 => new Wish('workflows.'.Str::lower($part[2]), ['name' => $part[1]]),
            preg_match('/\b(workflows|automations)\b/i', $text) === 1 && preg_match('/\b(what|which|show|list|my|any|how many)\b/i', $text) === 1 && preg_match('/\b(what (is|are) (a )?workflows?$|how (do|can|does|to))\b/i', $text) === 0 => new Wish('workflows.look'),
            default => null,
        };
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $flows = $this->mine($asker)->orderByDesc('is_on')->orderBy('name')->get();
        $on = $flows->where('is_on', true)->count();

        return new Found($flows->isEmpty() ? 'You have no workflows yet. Tell me what must happen by itself, and I build it.' : 'You have '.($flows->count() === 1 ? '1 workflow' : "{$flows->count()} workflows").", {$on} on.", 90,
            items: array_values($flows->take(6)->map(fn (Workflow $one): array => ['title' => $one->name, 'detail' => ($one->is_on ? 'On. ' : 'Off. ').(Triggers::all()[$one->trigger]->label ?? ''), 'action' => 'Open', 'href' => "/workflows/{$one->id}"])->all()),
            steps: [['kind' => 'link', 'label' => 'Open workflows', 'href' => '/workflows']]);
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        [$user, $role] = $this->both($asker);

        if ($skill !== 'workflows.add') {
            $on = $skill === 'workflows.on';
            $name = trim($said['name'] ?? '');
            $flows = $this->mine($asker)->where('is_on', ! $on)->whereLike('name', '%'.addcslashes($name, '%_\\').'%')->limit(5)->get();
            $flows->isEmpty() && throw new NotClear('I found no workflow called "'.$name.'" that is '.($on ? 'off' : 'on').'.');

            return array_values($flows->map(fn (Workflow $one): Card => new Card($on ? 'Switch on' : 'Switch off', ['Workflow' => $one->name, 'Starts' => Triggers::all()[$one->trigger]->label ?? ''], ['id' => $one->id], $on ? 'Switch on' : 'Switch off'))->all());
        }

        $wish = trim($said['wish'] ?? '');
        mb_strlen($wish) >= 8 || throw new NotClear('What must happen by itself? Say it like: when a new lead waits two hours, remind me.', 'wish');
        [$reply, $plan] = $this->drafter->draft($user, $role, $wish);
        $isReady = false;

        if ($plan === null) {
            // Without AI: the ready one that looks most like the wish. The person sees every step of it.
            $ready = Ready::for($role->role, $this->triggers->for($user, $role));
            // One for the whole team only when they speak of a team.
            preg_match('/\b(team|agents?|colleagues?|staff|everyone|someone)\b/i', $wish) === 1 || $ready = array_filter($ready, fn (array $one): bool => ! $one['is_team']);
            $like = Ready::like($wish, $ready)[0] ?? throw new NotClear(($reply->problem() ?? 'I could not build this.').' You can build it yourself under Workflows.');
            $plan = $this->plan->read($user, $role, $ready[$like])[0];
            $isReady = true;
        }

        [$plan, $wrong] = $this->plan->read($user, $role, $plan);
        $wrong === [] || throw new NotClear('I could not build this fully: '.reset($wrong).' Please say a little more, or build it under Workflows.', 'wish');

        return [new Card($isReady ? 'A ready workflow that fits' : 'New workflow', $this->tell($user, $role, $plan), $plan, 'Add and switch on')];
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        [$user, $role] = $this->both($asker);

        if ($skill !== 'workflows.add') {
            $flow = $this->mine($asker)->find((int) $exact['id']) ?? throw new NotClear('This workflow is gone.');
            $on = $skill === 'workflows.on';

            if ($on) {
                [, $wrong] = $this->plan->read($user, $role, [...$flow->only(['name', 'trigger', 'is_team', 'checks', 'steps']), 'clock' => $flow->clock ?? []]);
                $wrong === [] || throw new NotClear("{$flow->name}: ".reset($wrong).' Open it and change that first.');
            }

            $flow->update(['is_on' => $on, 'why_off' => null, 'turned_on_at' => $on ? now() : $flow->turned_on_at]);

            return new Done("{$flow->name} is ".($on ? 'on.' : 'off. What waited stops too.'), 'Open workflows', '/workflows');
        }

        // The same check as on the page: the rights may have changed since the plan.
        [$plan, $wrong] = $this->plan->read($user, $role, $exact);
        $wrong === [] || throw new NotClear(reset($wrong));
        $this->mine($asker)->count() < WorkflowsController::MOST || throw new NotClear('You have '.WorkflowsController::MOST.' workflows. Remove one first.');
        $flow = Workflow::query()->create([...$plan, 'is_on' => true, 'why_off' => null, 'turned_on_at' => now(), 'user_id' => $user->id, 'role' => $role->role, 'agency_id' => $role->agencyId]);
        $this->audit->record('workflow.added', "workflow:{$flow->id}", after: ['name' => $flow->name, 'trigger' => $flow->trigger]);

        return new Done("{$flow->name} is on.", 'Open the workflow', "/workflows/{$flow->id}");
    }

    /**
     * @param  array{name: string, trigger: string, is_team: bool, checks: list<array<string, mixed>>, steps: list<array<string, mixed>>, clock: array<string, mixed>|null}  $plan
     * @return array<string, string>
     */
    private function tell(User $user, RoleContext $role, array $plan): array
    {
        $trigger = $this->triggers->for($user, $role)[$plan['trigger']] ?? null;
        $people = $this->plan->people($user, $role, $trigger, $plan['is_team']);
        $who = fn (array $one): string => match ($one['to'] ?? 'me') {
            'me' => 'you', 'them' => 'the person it happened to', default => $people[$one['to']] ?? 'someone',
        };
        $say = fn (array $one): string => strtr((string) $one['words'], ['{news}' => '(what happened)', '{who}' => '(their name)', '{first}' => '(first name)', '{home}' => '(the home)']);
        $clock = $plan['clock'];
        $at = $clock === null ? '' : ' at '.$clock['at'].(isset($clock['day']) ? ', day '.$clock['day'] : ', '.implode(' ', array_map(fn (int $day): string => self::DAYS[$day], $clock['days'] ?? [])));
        $lines = ['Name' => $plan['name'], 'Starts' => ($trigger->label ?? '').$at.($plan['is_team'] ? ', for everyone in the team' : '')];

        foreach ($plan['checks'] as $one) {
            $lines['Only if'] = trim(($lines['Only if'] ?? '').' '.match ($one['what']) {
                'words' => ($one['is'] === 'not' ? 'without' : 'with')." the word \"{$one['value']}\".", 'hours' => ($one['is'] === 'out' ? 'Outside ' : 'Between ')."{$one['from']} and {$one['to']}.", default => $one['is'] === 'weekend' ? 'At the weekend.' : 'Monday to Friday.',
            });
        }

        foreach ($plan['steps'] as $at => $one) {
            $lines['Step '.($at + 1)] = match ($one['type']) {
                'wait' => $one['unit'] === 'morning' ? 'Wait until the next morning' : 'Wait '.$one['n'].' '.Str::plural(rtrim((string) $one['unit'], 's'), (int) $one['n']), 'check' => $one['is'] === 'seen' ? 'Go on only if it was seen' : 'Go on only if nobody looked yet',
                'tell' => 'Tell '.$who($one).': '.$say($one), 'task' => 'Task for '.$who($one).': '.$say($one), 'answer' => 'Answer them: '.$say($one), default => 'Send an email',
            };
        }

        return $lines;
    }

    /** @return Builder<Workflow> */
    private function mine(Asker $asker): Builder
    {
        [$user, $role] = $this->both($asker);

        return Workflow::query()->where(['user_id' => $user->id, 'role' => $role->role->value, 'agency_id' => $role->agencyId]);
    }

    /** @return array{User, RoleContext} */
    private function both(Asker $asker): array
    {
        $role = $this->role($asker);

        return $asker->user === null || $role === null ? throw new NotClear('Your role is not open yet.') : [$asker->user, $role];
    }

    private function role(Asker $asker): ?RoleContext
    {
        $role = $asker->role;

        return $asker->user !== null && $role !== null && ($role->status === 'active' || $role->role === Role::Admin) ? $role : null;
    }
}
