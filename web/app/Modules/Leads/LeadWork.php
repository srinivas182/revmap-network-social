<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Inbox\Contracts\Question;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Signatures;
use App\Platform\Events\EventRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What someone can do with a lead, the same from the board and from the assistant. */
final readonly class LeadWork
{
    public function __construct(private EventRecorder $events, private Alerts $alerts, private Conversations $talks, private Messenger $messenger, private Signatures $signatures) {}

    public function move(Lead $lead, Stage $stage, User $by, ?int $value = null, ?string $why = null): void
    {
        $isEnd = $stage->kind !== 'open';

        DB::transaction(function () use ($lead, $stage, $isEnd, $value, $why, $by): void {
            $moved = $lead->stage_id !== $stage->id;
            $was = $lead->stage->kind === 'won';
            $lead->update([
                'stage_id' => $stage->id, 'moved_at' => $moved ? now() : $lead->moved_at, 'ended_at' => $isEnd ? ($lead->ended_at ?? now()) : null,
                'value' => $stage->kind === 'won' ? ($value ?? $lead->value) : null, 'lost_why' => $stage->kind === 'lost' ? ($why ?? $lead->lost_why) : null,
            ]);
            // Moving someone on means they were spoken to.
            $moved && $lead->answered();
            $words = $stage->name.match (true) {
                $stage->kind === 'won' && $value !== null => ', $'.number_format($value), $stage->kind === 'lost' && $why !== null => ": {$why}", default => '',
            };
            $was !== ($stage->kind === 'won') && $this->events->record(new LeadWon($lead->id, $lead->kind, $lead->subject_id, ! $was));
            ($moved || $isEnd) && $lead->note('moved', $words, $by->id);
        });
    }

    /** The day of the inspection. For a home it also becomes a visit under Inspections, and the visitor gets an email. */
    public function inspect(Lead $lead, CarbonImmutable $at, User $by): void
    {
        DB::transaction(function () use ($lead, $at, $by): void {
            $before = $at->subHours(2);
            $lead->update(['remind_at' => $before->isFuture() ? $before->utc() : $at->utc(), 'remind_of' => 'Inspection '.$at->format('g:i a'), 'reminded_at' => null]);

            if ($lead->kind === 'home' && $lead->subject_id !== null) {
                $this->events->record(new InspectionChosen($lead->id, $lead->subject_id, $at->utc()->toIso8601String()));
            } else {
                $lead->note('booked', $at->format('l j F, g:i a'), $by->id);
            }
        });
    }

    public function give(Lead $lead, int $to, string $name, User $by): void
    {
        if ($lead->agent_id === $to) {
            return;
        }

        $lead->update(['agent_id' => $to, 'late_told_at' => null]);
        $lead->note('given', $name, $by->id);
        $this->talks->hand($lead->id, $to);
        $person = User::query()->whereKey($to)->first();
        $person === null || $person->id === $by->id || $this->alerts->given($person, $lead, $by);
    }

    /** @return int|null the conversation, or null when it went by email */
    public function write(Lead $lead, User $by, ?int $agency, string $subject, string $words): ?int
    {
        $talk = $this->talks->ofLead($lead->id) ?? $this->talks->open(new Question($lead->id, $lead->kind, $lead->subject_id, $lead->about, $agency, $lead->agent_id ?? $by->id, $lead->person_id, $lead->name, $lead->email, null), false);

        if ($talk !== null) {
            $this->talks->answer($talk, $by, $words);
        } else {
            $lines = array_values(array_filter(array_map(trim(...), preg_split('/\R\s*\R/', $words) ?: [])));
            $this->messenger->email((string) $lead->email, new Letter($subject, $subject, Str::before($lead->name, ' '), $lines, note: "{$by->name} wrote this. Answer this email to reach them.", replyTo: $by->email, signature: $this->signatures->of($by->id), key: 'leads.own'));
            $lead->note('email', "{$subject}\n\n{$words}", $by->id);
        }

        $lead->answered();

        return $talk;
    }
}
