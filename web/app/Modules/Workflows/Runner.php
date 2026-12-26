<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Messages\Contracts\OwnLetters;
use App\Modules\Tasks\Contracts\NewTask;
use App\Modules\Tasks\Contracts\TaskBook;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\RoleSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/** Does what a workflow says, step by step, and writes down what it did. */
final readonly class Runner
{
    /** Minutes that a person needs for the same thing, about. */
    public const SAVES = ['tell' => 1, 'task' => 2, 'answer' => 3, 'letter' => 3];

    public function __construct(private Notifier $notifier, private TaskBook $tasks, private Conversations $talks, private OwnLetters $letters, private RoleSource $roles, private Plan $plan, private Features $features) {}

    public function go(int $id): void
    {
        $run = Run::query()->with('workflow.user')->find($id);

        if ($run === null || ! in_array($run->status, ['ready', 'waiting'], true) || $run->due_at?->isFuture() === true) {
            return;
        }

        $flow = $run->workflow;
        $role = $this->role($flow);

        if (! $flow->is_on || $role === null || ! $this->features->enabled('module.workflows', $flow->user)) {
            $this->end($run, 'stopped', $role === null ? 'You do not have this role any more.' : 'The workflow was switched off.');

            return;
        }

        Context::add('workflow', $flow->id);

        try {
            while ($run->status !== 'stopped' && isset($flow->steps[$run->at_step])) {
                $step = $flow->steps[$run->at_step];

                if ($step['type'] === 'wait') {
                    $until = self::until($step, CarbonImmutable::now());
                    $run->note('Waits until '.$until->setTimezone('Australia/Melbourne')->format('l g:i a').'.');
                    $run->update(['status' => 'waiting', 'due_at' => $until, 'at_step' => $run->at_step + 1]);

                    return;
                }

                // The step and its place are saved together, so a second try never does it twice.
                DB::transaction(function () use ($run, $flow, $role, $step): void {
                    $this->step($run, $flow, $role, $step);
                    $run->at_step++;
                    $run->save();
                });
            }

            $run->status === 'stopped' || $this->end($run, 'done');
        } finally {
            Context::forget('workflow');
        }
    }

    /** @param array<string, mixed> $step */
    public static function until(array $step, CarbonImmutable $from): CarbonImmutable
    {
        if ($step['unit'] === 'morning') {
            $here = $from->setTimezone('Australia/Melbourne');
            $eight = $here->setTime(8, 0);

            return ($here->lt($eight) ? $eight : $eight->addDay())->utc();
        }

        return $from->add($step['unit'], (int) $step['n']);
    }

    /** @param array<string, mixed> $step */
    private function step(Run $run, Workflow $flow, RoleContext $role, array $step): void
    {
        if ($step['type'] === 'check') {
            $isUnread = $run->about_id !== null && $this->notifier->isUnread($run->about_id, $run->facts['key'] ?? '');
            $goesOn = $isUnread === ($step['is'] === 'unread');
            $run->note(($isUnread ? 'Nobody looked at it yet' : 'Someone looked at it already').($goesOn ? ', so it goes on.' : ', so it stops here.'));

            if (! $goesOn) {
                $run->fill(['status' => 'stopped', 'finished_at' => now(), 'due_at' => null]);
            }

            return;
        }

        $words = $this->filled((string) ($step['words'] ?? ''), $run);
        $to = $this->person($run, $flow, $role, (string) ($step['to'] ?? 'me'));
        $once = "flow.{$run->id}.{$run->at_step}";

        [$ok, $said] = match ($step['type']) {
            'tell' => $to === null ? [false, 'This person is not in the team any more.'] : [$this->tell($to, $flow, $run, $words, $once), "Told {$this->name($to, $flow)}: {$words}"],
            'task' => $to === null ? [false, 'This person is not in the team any more.'] : [$this->task($to, $flow, $run, $role, $step, $words, $once), "Gave {$this->name($to, $flow)} a task: {$words}"],
            'answer' => $this->answer($run, $flow, (string) $step['words']),
            'letter' => ($joined = User::query()->find($run->about_id)) !== null && $this->letters->send((string) $step['key'], $joined, $once) ? [true, 'Sent the email.'] : [false, 'The email did not go: it is gone, or news is off.'],
            default => [false, 'We do not know this step.'],
        };

        $run->note($ok ? $said : (in_array($step['type'], ['task'], true) && $to !== null ? 'Tasks are off, so no task was made.' : $said), $ok);

        if ($ok) {
            $run->done++;
            $run->saved += self::SAVES[$step['type']] ?? 0;
        }
    }

    private function tell(User $to, Workflow $flow, Run $run, string $words, string $once): bool
    {
        $by = $to->id === $flow->user_id ? "Your workflow: {$flow->name}" : "From {$flow->user->firstName()}, by a workflow";
        $this->notifier->tell($to, new Alert(AlertKind::Flow, $once, $words, $by, $this->link($to, $run, $flow)));

        return true;
    }

    /** @param array<string, mixed> $step */
    private function task(User $to, Workflow $flow, Run $run, RoleContext $role, array $step, string $words, string $once): bool
    {
        $isMine = $to->id === $flow->user_id;
        $agency = $isMine ? null : Plan::runs($role);

        return $this->tasks->give(new NewTask($to->id, $words, by: $isMine ? null : $flow->user_id, agencyId: $agency, details: $run->facts['title'] === $words ? null : $run->facts['title'], about: $run->facts['title'], link: $this->link($to, $run, $flow), dueOn: now('Australia/Melbourne')->addDays((int) $step['days'])->toDateString(), isUrgent: (bool) $step['urgent'], key: $once, kind: $isMine ? 'own' : ($agency === null ? 'staff' : 'team'))) !== null;
    }

    /** @return array{bool, string} */
    private function answer(Run $run, Workflow $flow, string $words): array
    {
        $thread = $this->thread($run);
        // In a team, the answer goes out in the name of the agent who got the lead.
        $by = User::query()->find($run->about_id);
        $asker = $thread === null || $by === null ? null : $this->talks->asker($thread, $by->id);

        if ($thread === null || $by === null || $asker === null) {
            return [false, 'There is no conversation to answer in.'];
        }

        $words = strtr($words, ['{first}' => $asker['first'], '{home}' => $asker['home']]);

        return $this->talks->auto($thread, $by, $this->filled($words, $run)) ? [true, "Answered {$asker['first']}: {$words}"] : [false, "{$asker['first']} had an answer already, so we sent none."];
    }

    private function thread(Run $run): ?int
    {
        $key = $run->facts['key'] ?? '';

        return match (1) {
            preg_match('/^chat\.(\d+)\./', $key, $part) => (int) $part[1],
            preg_match('/^lead\.(\d+)\./', $key, $part) => $this->talks->ofLead((int) $part[1]),
            default => null,
        };
    }

    /** Whom a step goes to, checked again each time: people leave. */
    private function person(Run $run, Workflow $flow, RoleContext $role, string $to): ?User
    {
        $id = match ($to) {
            'me' => $flow->user_id, 'them' => $run->about_id, default => (int) $to
        };
        $may = $to === 'me' || $to === 'them' || isset($this->plan->people($flow->user, $role, null, false)[$to]);

        return $may ? User::query()->whereKey($id)->whereNull('suspended_at')->first() : null;
    }

    private function filled(string $words, Run $run): string
    {
        return strtr($words, ['{news}' => $run->facts['title'], '{who}' => $run->about_id === null ? '' : (string) User::query()->whereKey($run->about_id)->value('name')]);
    }

    private function name(User $to, Workflow $flow): string
    {
        return $to->id === $flow->user_id ? 'you' : $to->name;
    }

    /** A lead or a chat opens only for whom it is. Someone else gets the page they can open. */
    private function link(User $to, Run $run, Workflow $flow): string
    {
        return $to->id === $run->about_id || $run->about_id === null || ($to->id === $flow->user_id && ! str_starts_with($run->facts['link'], '/messages')) ? $run->facts['link'] : '/tasks';
    }

    private function role(Workflow $flow): ?RoleContext
    {
        if ($flow->user->suspended_at !== null) {
            return null;
        }

        foreach ($this->roles->all($flow->user) as $one) {
            if ($one->role === $flow->role && $one->agencyId === $flow->agency_id && ($one->status === 'active' || $one->role === Role::Admin)) {
                return ! $flow->is_team || Plan::runs($one) !== null ? $one : null;
            }
        }

        return null;
    }

    private function end(Run $run, string $status, ?string $why = null): void
    {
        $why === null || $run->note($why, false);
        $run->update(['status' => $status, 'finished_at' => now(), 'due_at' => null]);
    }
}
