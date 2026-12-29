<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Features\Features;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\Plan;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use App\Platform\Support\PlainTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** "Which leads wait?", "Add a note to Ben: wants a garden" and "Move Ben to Offer". */
final readonly class LeadSkills implements ProvidesSkills
{
    public function __construct(private Board $board, private LeadWork $work, private Features $features, private AgencyDirectory $directory, private Messenger $messenger) {}

    public function skills(Asker $asker): array
    {
        if (! $this->may($asker)) {
            return [];
        }

        $stages = Board::stages($this->board->key($this->user($asker)))->pluck('name')->implode(', ');

        return [
            new Skill('leads.look', 'Show their leads: people who asked about a home or a job. "Which leads wait for me?"', ['which' => 'waiting, late, hot, new, won or all', 'stage' => "one of: {$stages}; only if they name one", 'name' => 'the name of the person, if they said one'], false),
            new Skill('leads.note', 'Write a note on a lead. "Add a note to Ben: wants a garden"', ['name' => 'the name of the lead', 'words' => 'the note, in their own words']),
            new Skill('leads.move', 'Move a lead to another stage. "Move Ben to Offer"', ['name' => 'the name of the lead', 'stage' => "one of: {$stages}", 'value' => 'dollars, only when won and they said it', 'why' => 'the reason, only when lost and they said it']),
            new Skill('leads.remind', 'Set a reminder on a lead. "Remind me on Friday 10am to call Ben back" when Ben is a lead', ['name' => 'the name of the lead', 'when' => 'the day and time as they said it, such as friday 10am', 'of' => 'what about, short']),
            new Skill('leads.message', 'Send a message to a lead. "Write to Ben that the contract is ready"', ['name' => 'the name of the lead', 'words' => 'the message to the person, written as from the user, only with what they said']),
            ...($this->team() === [] ? [] : [new Skill('leads.give', 'Give a lead to a colleague. "Give Ben to Noah"', ['name' => 'the name of the lead', 'to' => 'the name of the colleague'])]),
        ];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        if (! $this->may($asker)) {
            return null;
        }

        $text = trim((string) preg_replace('/^(?:(?:please|can you|could you|hey|ok)[ ,]+)+/i', '', trim($words)), " \t?!.");

        if (preg_match('/^(?:(?:add|write|put|save|leave|make)(?: an?| the)? )?note (?:to|on|for|about|in)(?: the)?(?: lead)? (.{2,60}?)(?:\s*[:,-]\s*| that | saying )(.{2,})$/iu', $text, $part) === 1) {
            return new Wish('leads.note', ['name' => $part[1], 'words' => $part[2]]);
        }

        if (preg_match('/^(?:add|write|put|save|leave|make)(?: an?| the)? note(?: (?:to|on|for)(?: this| the)?(?: lead)?)?(?:\s*[:,-]\s*(.{2,}))?$/iu', $text, $part) === 1) {
            return new Wish('leads.note', ['name' => '', 'words' => $part[1] ?? '']);
        }

        if (preg_match('/^(?:give|assign|hand|pass)(?: the)?(?: lead)? (.{2,60}?) to (.{2,60})$/iu', $text, $part) === 1 && $this->team() !== [] && preg_match('/\b(task|to-?do)\b/i', $text) !== 1) {
            return new Wish('leads.give', ['name' => $part[1], 'to' => $part[2]]);
        }

        if (preg_match('/^(?:move|put|set|change|mark)(?: the)?(?: lead)? (.{2,60}?) (?:to|in|into|as)(?: the)? (.{2,40}?)(?: stage| column)?$/iu', $text, $part) === 1 && $this->stage($asker, $part[2]) !== null) {
            return new Wish('leads.move', ['name' => $part[1], 'stage' => $part[2]]);
        }

        if (preg_match('/^(?:send|write)(?: an?| the)?(?: message| email| answer| reply)? to(?: the)?(?: lead)? (.{2,60}?)(?:\s*[:,-]\s*| that | saying )(.{2,})$/iu', $text, $part) === 1) {
            return new Wish('leads.message', ['name' => $part[1], 'words' => mb_strtoupper(mb_substr($part[2], 0, 1)).mb_substr($part[2], 1)]);
        }

        if (preg_match('/\b(call back|who (should|do|must|can) i (call|answer|write)|who waits)\b/i', $text) === 1 && preg_match('/\b(task|remind|note)\b/i', $text) !== 1) {
            return new Wish('leads.look', ['which' => 'waiting']);
        }

        if (preg_match('/\bleads? (?:are )?(?:in|at|on)(?: the)? (.{2,40}?)(?: stage| column)?$/iu', $text, $part) === 1 && $this->stage($asker, $part[1]) !== null) {
            return new Wish('leads.look', ['stage' => $part[1]]);
        }

        // A question how something works is for the help pages.
        if (preg_match('/\bleads?\b/i', $text) !== 1 || preg_match('/\b(what|which|show|list|any|how many|my|waiting|late|hot|new|who)\b/i', $text) !== 1 || preg_match('/\b(what (is|does) an? lead|how (do|can|does|to)|create|add|move|note|give|assign|workflow|task|call first|when(ever)?|every|each time|if|write|send|remind)\b/i', $text) === 1) {
            return null;
        }

        return new Wish('leads.look', ['which' => match (true) {
            preg_match('/\b(late|overdue)\b/i', $text) === 1 => 'late', preg_match('/\b(wait\w*|unanswered|not answered)\b/i', $text) === 1 => 'waiting', preg_match('/\b(hot|best)\b/i', $text) === 1 => 'hot', preg_match('/\b(new|today|this week)\b/i', $text) === 1 => 'new', preg_match('/\bwon\b/i', $text) === 1 => 'won', default => 'all',
        }]);
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $user = $this->user($asker);
        $which = $said['which'] ?? 'all';
        $stage = ($said['stage'] ?? '') === '' ? null : $this->stage($asker, $said['stage']);
        $name = trim($said['name'] ?? '');
        $leads = $this->board->leads($user)->with('stage')->whereNull('cleared_at')
            ->when($name !== '', fn (Builder $query) => $query->whereLike('name', self::like($name)))
            ->when($stage !== null, fn (Builder $query) => $query->where('stage_id', $stage?->id))
            ->when($name === '' && $stage === null, fn (Builder $query) => match ($which) {
                'waiting' => $query->unanswered(), 'late' => $query->unanswered()->where('created_at', '<', now()->subHours(4)), 'hot' => $query->whereNull('ended_at')->where('score', '>=', 60), 'new' => $query->where('created_at', '>', now()->subDays(7)),
                'won' => $query->whereHas('stage', fn (Builder $one) => $one->where('kind', 'won')), default => $query->whereNull('ended_at'),
            });
        $total = (clone $leads)->count();
        $some = $leads->orderByRaw('answered_at is null desc')->orderByDesc('score')->orderByDesc('id')->limit(6)->get();
        $what = match (true) {
            $name !== '' => " called {$name}", $stage !== null => " in {$stage->name}", default => ['waiting' => ' waiting for an answer', 'late' => ' that wait too long', 'hot' => ' that are hot', 'new' => ' from the last 7 days', 'won' => ' that you won'][$which] ?? ' open now',
        };

        return new Found($total === 0 ? "You have no leads{$what}." : 'You have '.($total === 1 ? '1 lead' : "{$total} leads")."{$what}.", 90, items: array_values($some->map(fn (Lead $one): array => ['title' => $one->name, 'detail' => "{$one->stage->name}. {$one->about}", 'action' => 'Open', 'href' => "/leads/{$one->id}"])->all()), steps: [['kind' => 'link', 'label' => 'Open the board', 'href' => '/leads']]);
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        $words = trim($said['words'] ?? '');
        $leads = $this->find($asker, trim($said['name'] ?? ''));

        return array_values($leads->map(function (Lead $lead) use ($skill, $said, $asker, $words): Plan {
            $who = ['Lead' => $lead->name, 'About' => $lead->about];

            return match ($skill) {
                'leads.note' => mb_strlen($words) < 2 ? throw new NotClear("What shall I write on {$lead->name}?", 'words') : new Plan('Write a note', ['Lead' => $lead->name, 'Note' => mb_substr($words, 0, 2000)], ['id' => $lead->id, 'words' => mb_substr($words, 0, 2000)], 'Save the note'),
                'leads.move' => $this->toStage($lead, $asker, $said),
                'leads.remind' => new Plan('Set a reminder', array_filter([...$who, 'When' => self::time($said['when'] ?? '')->format('l j F, g:i a'), 'Of' => trim($said['of'] ?? '')]), ['id' => $lead->id, 'at' => self::time($said['when'] ?? '')->utc()->toIso8601String(), 'of' => mb_substr(trim($said['of'] ?? ''), 0, 120)], 'Remind me'),
                'leads.message' => mb_strlen($words) < 2 ? throw new NotClear("What shall I write to {$lead->name}?", 'words') : ($lead->email === null || ! $this->messenger->canEmail() ? throw new NotClear("{$lead->name} gave no email. Please call them.") : new Plan("Send to {$lead->name}", ['Message' => mb_substr($words, 0, 2000)], ['id' => $lead->id, 'words' => mb_substr($words, 0, 2000)], 'Send it')),
                'leads.give' => $this->toColleague($lead, trim($said['to'] ?? '')),
                default => throw new NotClear('I cannot do that.'),
            };
        })->all());
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        $user = $this->user($asker);
        $this->may($asker) || throw new NotClear('Leads are not open for you in this role.');
        $lead = $this->board->leads($user)->with('stage')->whereNull('cleared_at')->find((int) $exact['id']) ?? throw new NotClear('This lead is gone.');
        $open = ["Open the {$lead->word()}", $lead->link()];

        switch ($skill) {
            case 'leads.note':
                $lead->note('note', (string) $exact['words'], $user->id);

                return new Done("Your note is on {$lead->name}.", ...$open);
            case 'leads.move':
                $stage = Stage::query()->where('board', $lead->board)->find((int) $exact['stage']) ?? throw new NotClear('This stage is gone.');
                $this->work->move($lead, $stage, $user, $exact['value'] ?? null, $exact['why'] ?? null);

                return new Done("{$lead->name} is now in {$stage->name}.", ...$open);
            case 'leads.remind':
                $lead->update(['remind_at' => CarbonImmutable::parse($exact['at']), 'remind_of' => $exact['of'] === '' ? null : $exact['of'], 'reminded_at' => null]);
                $lead->note('reminder', $exact['of'] === '' ? null : $exact['of'], $user->id);

                return new Done('We will remind you.', ...$open);
            case 'leads.message':
                $lead->email === null && throw new NotClear("{$lead->name} gave no email.");
                $talk = $this->work->write($lead, $user, $this->board->agency(), "About {$lead->about}", (string) $exact['words']);

                return new Done("Sent to {$lead->name}.", ...($talk === null ? $open : ['Open the chat', "/messages/{$talk}"]));
            case 'leads.give':
                $name = $this->team()[(int) $exact['to']] ?? throw new NotClear('This person is not in your team any more.');
                $this->work->give($lead, (int) $exact['to'], $name, $user);

                return new Done("{$name} looks after {$lead->name} now.", ...$open);
            default:
                throw new NotClear('I cannot do that.');
        }
    }

    /** @param array<string, string> $said */
    private function toStage(Lead $lead, Asker $asker, array $said): Plan
    {
        $stage = $this->stage($asker, $said['stage'] ?? '', $lead) ?? throw new NotClear('To which stage? You have '.$lead->stages()->pluck('name')->implode(', ').'.', 'stage');
        $stage->id === $lead->stage_id && throw new NotClear("{$lead->name} is already in {$stage->name}.");
        $value = $stage->kind === 'won' ? (int) preg_replace('/\D/', '', $said['value'] ?? '') : 0;
        $why = $stage->kind === 'lost' ? mb_substr(trim($said['why'] ?? ''), 0, 60) : '';

        return new Plan('Move a lead', array_filter(['Lead' => $lead->name, 'From' => $lead->stage->name, 'To' => $stage->name, 'Value' => $value > 0 ? '$'.number_format($value) : '', 'Reason' => $why]), ['id' => $lead->id, 'stage' => $stage->id, 'value' => $value > 0 && $value <= 999_999_999 ? $value : null, 'why' => $why === '' ? null : $why], 'Move');
    }

    private function toColleague(Lead $lead, string $name): Plan
    {
        $fit = array_filter($this->team(), fn (string $one): bool => $name !== '' && Str::contains(Str::lower($one), Str::lower($name)));
        count($fit) === 1 || throw new NotClear($fit === [] ? 'To whom? In your team are '.implode(', ', array_slice($this->team(), 0, 8)).'.' : 'Which one: '.implode(' or ', $fit).'?', 'to');

        return new Plan('Give a lead', ['Lead' => $lead->name, 'To' => reset($fit)], ['id' => $lead->id, 'to' => array_key_first($fit)], 'Give it');
    }

    /** @return array<int, string> whom this person may give a lead */
    private function team(): array
    {
        return $this->board->agency() !== null && $this->board->seesAll() ? $this->directory->team((int) $this->board->agency()) : [];
    }

    /** @return Collection<int, Lead> */
    private function find(Asker $asker, string $name): Collection
    {
        $name = trim((string) preg_replace('/\b(the|this|lead|my|him|her|them)\b/i', '', $name));

        // "Add a note: wants a garden", while the lead is open on the screen.
        if ($name === '' && preg_match('#^/(?:leads|enquiries)/(\d+)#', $asker->at, $part) === 1) {
            $open = $this->board->leads($this->user($asker))->with('stage')->whereNull('cleared_at')->whereKey((int) $part[1])->get();

            if ($open->isNotEmpty()) {
                return $open;
            }
        }

        mb_strlen($name) >= 2 || throw new NotClear('Which lead? Say the name.', 'name');
        $leads = $this->board->leads($this->user($asker))->with('stage')->whereNull('cleared_at')->whereLike('name', self::like($name))->orderByRaw('ended_at is not null')->orderByDesc('id')->limit(5)->get();

        return $leads->isEmpty() ? throw new NotClear("I found no lead called {$name}.") : $leads;
    }

    private function stage(Asker $asker, string $name, ?Lead $lead = null): ?Stage
    {
        $name = Str::lower(trim($name));
        $stages = $lead?->stages() ?? Board::stages($this->board->key($this->user($asker)));

        return $name === '' ? null : ($stages->first(fn (Stage $one): bool => Str::lower($one->name) === $name) ?? $stages->first(fn (Stage $one): bool => $one->kind === $name) ?? $stages->first(fn (Stage $one): bool => mb_strlen($name) > 2 && str_starts_with(Str::lower($one->name), $name)));
    }

    private static function time(string $at): CarbonImmutable
    {
        $read = PlainTime::read("x {$at}", CarbonImmutable::now('Australia/Melbourne')->startOfDay());
        $time = $read['due_on'] === null ? null : CarbonImmutable::parse("{$read['due_on']} ".($read['due_at'] ?? '09:00'), 'Australia/Melbourne');

        return $time !== null && $time->isFuture() && $time->lt(now()->addYear()) ? $time : throw new NotClear('When? Say a day and a time that is still to come, such as Friday at 10am.', 'when');
    }

    private static function like(string $name): string
    {
        return '%'.addcslashes($name, '%_\\').'%';
    }

    private function may(Asker $asker): bool
    {
        $role = $asker->role;

        return $asker->user !== null && $role !== null && in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser], true) && $role->can(Permission::Leads) && $this->features->enabled('leads.on', $asker->user);
    }

    private function user(Asker $asker): User
    {
        return $asker->user ?? throw new NotClear('Please sign in first.');
    }
}
