<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Reply;
use App\Modules\Assistant\Contracts\Task;
use App\Platform\Roles\RoleContext;

/** Turns plain words into a workflow. The AI only chooses from what this person may do, and every part is checked again. */
final readonly class Drafter
{
    private const RULES = 'You turn one wish into one workflow for a property website in Australia. Answer with JSON only, no other text: {"name": "at most 60 letters", "trigger": "one id of the list", "is_team": false, "checks": [], "steps": [], "clock": null}. checks: {"what":"words","is":"has" or "not","value":"..."}, {"what":"hours","is":"in" or "out","from":"08:00","to":"18:00"}, {"what":"days","is":"week" or "weekend"}. steps, in order: {"type":"wait","n":2,"unit":"minutes","hours","days" or "morning"}, {"type":"check","is":"unread" or "seen"} goes on only when the person did not look yet, or did look; {"type":"tell","to":"me","words":"..."}, {"type":"task","to":"me","words":"...","days":0,"urgent":false}, {"type":"answer","words":"..."} sends an answer to the person who asked, only when the trigger says (answer). In words you may use {news} for what happened, and in an answer {first} and {home}. A trigger by the clock needs "clock": {"at":"08:00","days":[1]} with 1 for Monday, or {"at":"09:00","day":1} for a month. Use "to" ids of the list only. Plain, short, friendly words. Never promise a price, a legal result or a time that the wish does not say. If the wish does not fit any trigger, answer {"trigger": ""}.';

    public function __construct(private AiDesk $desk, private Plan $plan, private Triggers $triggers) {}

    /** @return array{0: Reply, 1: array<string, mixed>|null} the answer, and the workflow with only the parts that this person may use */
    public function draft(User $user, RoleContext $role, string $wish): array
    {
        $lines = array_map(fn (Trigger $one): string => "{$one->id}: {$one->label}".($one->canAnswer ? ' (answer)' : '').($one->forTeam && Plan::runs($role) !== null ? ' (may be is_team)' : ''), $this->triggers->for($user, $role));
        $people = $this->plan->people($user, $role, null, false);
        $facts = "The wish: {$wish}\n\nTriggers:\n".implode("\n", $lines)."\n\n\"to\" ids:\n".implode("\n", array_map(fn (string $id, string $name): string => "{$id}: {$name}", array_map(strval(...), array_keys($people)), $people)).(Plan::runs($role) === null ? '' : "\nthem: the person it happened to, only with is_team");
        $reply = $this->desk->ask($user, $role->agencyId, Task::FlowDraft, self::RULES, $facts, 260, fn (string $text): bool => self::json($text) !== null);
        $json = $reply->text === null ? null : self::json($reply->text);

        return $json === null ? [$reply, null] : [$reply, $this->plan->read($user, $role, $json)[0]];
    }

    /** @return array<string, mixed>|null */
    public static function json(string $text): ?array
    {
        $from = strpos($text, '{');
        $to = strrpos($text, '}');
        $found = $from === false || $to === false ? null : json_decode(substr($text, $from, $to - $from + 1), true);

        return is_array($found) && is_string($found['trigger'] ?? null) && $found['trigger'] !== '' && is_array($found['steps'] ?? null) ? $found : null;
    }
}
