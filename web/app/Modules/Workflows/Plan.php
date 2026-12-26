<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Modules\Messages\Contracts\OwnLetters;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

/** Checks that a workflow is right, and that it stays inside what this person may do. */
final readonly class Plan
{
    public const MOST_STEPS = 12;

    public const UNITS = ['minutes' => 60, 'hours' => 60, 'days' => 60, 'morning' => 1];

    /** What may stand in the words, and is filled in each time. */
    public const MARKS = ['news' => 'What happened', 'who' => 'Whom it happened to'];

    public const ANSWER_MARKS = ['first' => 'First name', 'home' => 'What they ask about'];

    public function __construct(private Triggers $triggers, private AgencyDirectory $directory, private OwnLetters $letters) {}

    /** The agency whose people this person may give work to. */
    public static function runs(RoleContext $role): ?int
    {
        return $role->agencyId !== null && $role->status === 'active' && in_array($role->role, [Role::Agency, Role::Staff], true) && $role->can(Permission::Team) ? $role->agencyId : null;
    }

    /** @return array<string, string> whom a step can go to */
    public function people(User $user, RoleContext $role, ?Trigger $trigger, bool $isTeam): array
    {
        $agency = self::runs($role);
        $team = $agency === null ? [] : $this->directory->everyone($agency);
        $staff = $role->role === Role::Admin ? User::query()->where('is_staff', true)->whereNull('suspended_at')->orderBy('name')->pluck('name', 'id')->map(fn (mixed $name): string => (string) $name)->all() : [];
        $found = ['me' => 'Me'];
        $isTeam && $trigger?->forTeam === true && $agency !== null && $found['them'] = 'The person it happened to';

        foreach ($team + $staff as $id => $name) {
            $id === $user->id || $found[(string) $id] = $name;
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{0: array{name: string, trigger: string, is_team: bool, checks: list<array<string, mixed>>, steps: list<array<string, mixed>>, clock: array<string, mixed>|null}, 1: array<string, string>} only what we know, and what is wrong
     */
    public function read(User $user, RoleContext $role, array $plan): array
    {
        $wrong = [];
        $trigger = $this->triggers->for($user, $role)[(string) ($plan['trigger'] ?? '')] ?? null;
        $trigger === null && $wrong['trigger'] = 'Choose what starts it.';
        $isTeam = (bool) ($plan['is_team'] ?? false) && $trigger?->forTeam === true && self::runs($role) !== null;
        $name = trim(self::words($plan['name'] ?? '', 80));
        $name === '' && $wrong['name'] = 'Give it a name.';
        $checks = $trigger === null || $trigger->isClock ? [] : $this->checks($plan['checks'] ?? [], $wrong);
        $steps = $this->steps($plan['steps'] ?? [], $trigger, $this->people($user, $role, $trigger, $isTeam), $role, $wrong);

        return [['name' => $name, 'trigger' => $trigger->id ?? '', 'is_team' => $isTeam, 'checks' => $checks, 'steps' => $steps, 'clock' => $trigger?->isClock === true ? $this->clock($plan['clock'] ?? [], $trigger, $wrong) : null], $wrong];
    }

    /**
     * @param  array<string, string>  $wrong
     * @return list<array<string, mixed>>
     */
    private function checks(mixed $checks, array &$wrong): array
    {
        $found = [];

        foreach (is_array($checks) ? array_slice(array_values($checks), 0, 5) : [] as $at => $one) {
            $what = is_array($one) ? ($one['what'] ?? null) : null;

            if ($what === 'words') {
                $value = trim(self::words($one['value'] ?? '', 80));
                $value === '' ? $wrong["checks.{$at}"] = 'Which word?' : $found[] = ['what' => 'words', 'is' => ($one['is'] ?? '') === 'not' ? 'not' : 'has', 'value' => $value];
            } elseif ($what === 'hours') {
                [$from, $to] = [(string) ($one['from'] ?? ''), (string) ($one['to'] ?? '')];
                self::isTime($from) && self::isTime($to) && $from !== $to ? $found[] = ['what' => 'hours', 'is' => ($one['is'] ?? '') === 'out' ? 'out' : 'in', 'from' => $from, 'to' => $to] : $wrong["checks.{$at}"] = 'From when until when?';
            } elseif ($what === 'days') {
                $found[] = ['what' => 'days', 'is' => ($one['is'] ?? '') === 'weekend' ? 'weekend' : 'week'];
            }
        }

        return $found;
    }

    /**
     * @param  array<string, string>  $people
     * @param  array<string, string>  $wrong
     * @return list<array<string, mixed>>
     */
    private function steps(mixed $steps, ?Trigger $trigger, array $people, RoleContext $role, array &$wrong): array
    {
        $found = [];
        $does = 0;
        $steps = is_array($steps) ? array_values($steps) : [];
        count($steps) > self::MOST_STEPS && $wrong['steps'] = 'At most '.self::MOST_STEPS.' steps.';

        foreach (array_slice($steps, 0, self::MOST_STEPS) as $at => $one) {
            $one = is_array($one) ? $one : [];
            $words = trim(self::words($one['words'] ?? '', 1000));
            $to = (string) ($one['to'] ?? 'me');
            $say = function (string $what) use (&$wrong, $at): void {
                $wrong["steps.{$at}"] ??= $what;
            };

            switch ($one['type'] ?? null) {
                case 'wait':
                    $unit = isset(self::UNITS[$one['unit'] ?? '']) ? (string) $one['unit'] : 'hours';
                    $n = max(1, min(self::UNITS[$unit], (int) ($one['n'] ?? 1)));
                    $found[] = ['type' => 'wait', 'n' => $n, 'unit' => $unit];
                    break;
                case 'check':
                    $trigger?->kind === null ? $say('This works only when news starts it.') : $found[] = ['type' => 'check', 'is' => ($one['is'] ?? '') === 'seen' ? 'seen' : 'unread'];
                    break;
                case 'tell':
                    isset($people[$to]) || $say('Choose who hears it.');
                    $words === '' && $say('What do we tell them?');
                    $found[] = ['type' => 'tell', 'to' => $to, 'words' => $words];
                    $does++;
                    break;
                case 'task':
                    isset($people[$to]) || $say('Choose who does it.');
                    $words === '' && $say('What must be done?');
                    $found[] = ['type' => 'task', 'to' => $to, 'words' => mb_substr($words, 0, 150), 'days' => max(0, min(60, (int) ($one['days'] ?? 0))), 'urgent' => (bool) ($one['urgent'] ?? false)];
                    $does++;
                    break;
                case 'answer':
                    $trigger?->canAnswer === true || $say('There is nobody to answer here.');
                    $words === '' && $say('Write the answer.');
                    $found[] = ['type' => 'answer', 'words' => $words];
                    $does++;
                    break;
                case 'letter':
                    $key = (string) ($one['key'] ?? '');
                    $role->role === Role::Admin && in_array($trigger?->id, ['sre.joined', 'sre.paid'], true) || $say('Only for a person who joins or buys.');
                    isset($this->letters->names()[$key]) || $say('Choose an email.');
                    $found[] = ['type' => 'letter', 'key' => $key];
                    $does++;
                    break;
                default:
                    $say('We do not know this step.');
            }
        }

        $does === 0 && $wrong['steps'] ??= 'Add at least one thing to do.';

        return $found;
    }

    /**
     * @param  array<string, string>  $wrong
     * @return array<string, mixed>|null
     */
    private function clock(mixed $clock, Trigger $trigger, array &$wrong): ?array
    {
        $at = (string) (is_array($clock) ? ($clock['at'] ?? '') : '');

        if (! self::isTime($at)) {
            $wrong['clock'] = 'At what time?';

            return null;
        }

        if ($trigger->id === 'time.month') {
            // Every month has a day 28.
            return ['at' => $at, 'day' => max(1, min(28, (int) ($clock['day'] ?? 1)))];
        }

        $days = array_values(array_unique(array_filter(array_map(intval(...), is_array($clock['days'] ?? null) ? $clock['days'] : []), fn (int $day): bool => $day >= 1 && $day <= 7)));
        sort($days);
        $days === [] && $wrong['clock'] = 'On which days?';

        return ['at' => $at, 'days' => $days];
    }

    private static function isTime(string $at): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $at) === 1;
    }

    private static function words(mixed $words, int $most): string
    {
        return is_string($words) ? mb_substr($words, 0, $most) : '';
    }
}
