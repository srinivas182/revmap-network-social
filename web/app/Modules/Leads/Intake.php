<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Inbox\Contracts\Question;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Events\EventRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Keeps a question, scores it, and tells the one person it is for, at once. */
final class Intake
{
    public function __construct(private readonly Score $score, private readonly EventRecorder $events, private readonly Alerts $alerts, private readonly Conversations $talks, private readonly ShareTrail $trail) {}

    /** @param array<string, mixed> $input checked already */
    public function take(Target $target, array $input, ?User $user): Lead
    {
        [$lead, $isNew] = DB::transaction(function () use ($target, $input, $user): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["leads.{$target->kind}.{$target->subject}"]);
            $email = isset($input['email']) ? Str::lower($input['email']) : null;
            $phone = $input['phone'] ?? null;
            // The same person who asks again about the same thing is one lead, not two.
            $lead = Lead::query()->where(['board' => $target->board, 'list' => 'ask', 'kind' => $target->kind, 'subject_id' => $target->subject])->whereNull('ended_at')->whereNull('cleared_at')->where('created_at', '>', now()->subDays(30))
                // Two people can share a phone. Two members are two leads, whatever they type.
                ->when($user !== null, fn ($query) => $query->where(fn ($any) => $any->whereNull('person_id')->orWhere('person_id', $user?->id)))
                ->where(fn ($any) => $any->when($email !== null, fn ($query) => $query->orWhere('email', $email))->when($phone !== null, fn ($query) => $query->orWhere('phone', $phone)))->latest('id')->first();
            $isNew = $lead === null;
            $wants = array_values($input['wants'] ?? []);

            if ($lead === null) {
                $lead = Lead::query()->create([
                    'board' => $target->board, 'stage_id' => Board::stages($target->board)->firstOrFail()->id, 'kind' => $target->kind, 'subject_id' => $target->subject, 'about' => mb_substr($target->about, 0, 200), 'agent_id' => $target->agent, 'person_id' => $user?->id,
                    'name' => $input['name'], 'email' => $email, 'phone' => $phone, 'message' => $input['message'] ?? null, 'wants' => $wants, 'agreed' => $target->agreement(), 'moved_at' => now(),
                ]);
                $lead->note('came', $input['message'] ?? null, null);
                $this->events->record(new LeadCame($lead->id, $lead->kind, $lead->subject_id));
            } else {
                // They wrote again, so they wait for an answer again.
                $lead->fill(['email' => $lead->email ?? $email, 'phone' => $lead->phone ?? $phone, 'message' => $input['message'] ?? $lead->message, 'wants' => array_values(array_unique([...$lead->wants, ...$wants])), 'person_id' => $lead->person_id ?? $user?->id, 'answered_at' => null, 'late_told_at' => null])->save();
                $lead->note('again', $input['message'] ?? null, null);
            }

            $lead->kind === 'home' && $this->trail->step((int) $lead->subject_id, 'asked', "lead:{$lead->id}", $user);
            $lead->kind === 'home' && in_array('contract', $wants, true) && $this->trail->step((int) $lead->subject_id, 'contract', "lead:{$lead->id}", $user);
            $asked = DB::table('lead_events')->where('lead_id', $lead->id)->whereIn('kind', ['came', 'again'])->count();
            $lead->update($this->score->of($lead, $asked));

            return [$lead, $isNew];
        });

        $wants = array_map(fn (string $one): string => app(AskTypes::class)->label($one), array_diff($input['wants'] ?? [], ['question', 'call']));
        $words = trim(($input['message'] ?? '').($wants === [] ? '' : "\n\nI would like: ".implode(', ', $wants).'.'));
        $this->talks->open(new Question($lead->id, $lead->kind, $lead->subject_id, $lead->about, $target->agency(), $lead->agent_id ?? $target->tell, $lead->person_id, $lead->name, $lead->email, $words === '' ? null : $words));
        $this->alerts->came($lead, $target, $isNew);

        return $lead;
    }
}
