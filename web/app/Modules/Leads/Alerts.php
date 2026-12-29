<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use Illuminate\Support\Facades\DB;

/** Emails and texts about leads. The details of a person go only to the one who gets the lead. */
final class Alerts
{
    public function __construct(private readonly Messenger $messenger, private readonly Notifier $notifier) {}

    public function came(Lead $lead, Target $target, bool $isNew): void
    {
        $user = $target->tell === null ? null : User::query()->whereKey($target->tell)->first();

        if ($user !== null) {
            $wants = array_map(fn (string $one): string => app(AskTypes::class)->label($one), $lead->wants);
            $lines = array_values(array_filter([$lead->about, implode(', ', array_filter([$lead->phone, $lead->email])), $wants === [] ? null : 'Wants: '.implode(', ', $wants), $lead->message]));
            $title = ($isNew ? 'New '.$lead->word().': ' : 'Asked again: ').$lead->name;
            $letter = new Letter($title, $isNew ? "{$lead->name} is waiting for you" : "{$lead->name} asked again", $user->firstName(), $lines, button: "Open the {$lead->word()}", link: url($lead->link()), note: 'Whoever answers first is often the one who gets the job.', replyTo: $lead->email, key: 'leads.new');
            $this->notifier->tell($user, new Alert(AlertKind::Lead, "lead.{$lead->id}.".DB::table('lead_events')->where('lead_id', $lead->id)->max('id'), $title, $lead->about, $lead->link(), $letter, $lead->phone === null ? "{$title}. ".url($lead->link()) : "{$title}, {$lead->phone}. ".url($lead->link())));
        }

        // The words they wrote are not repeated, so this form cannot be used to send someone else a message.
        // A booked call has its own email, with the time.
        $isNew && ! $target->isCall && $lead->email !== null && $this->messenger->canEmail() && $this->messenger->email($lead->email, new Letter("We sent your details to {$target->to}", 'Your question is on its way', 'there', ["We sent it to {$target->to}, and to nobody else.", "It was about: {$lead->about}", 'They will answer you directly.'], note: 'Was this not you? Then you can ignore this email.', key: 'leads.sent'));
    }

    /** In the bell and on the phone, without another email. */
    public function nudge(User $user, Lead $lead): void
    {
        $minutes = (int) $lead->created_at->diffInMinutes(now());
        $this->notifier->tell($user, new Alert(AlertKind::Lead, "lead.{$lead->id}.nudge", "{$lead->name} waits for {$minutes} minutes", $lead->about, $lead->link()));
    }

    /** @param list<string> $names */
    public function late(User $user, int $total, array $names): void
    {
        $words = $total === 1 ? '1 person is' : "{$total} people are";
        $this->write($user, 'late.'.now()->format('YmdHi'), '/enquiries?show=late', new Letter("{$words} still waiting for your answer", "{$words} waiting", $user->firstName(), [implode(', ', array_slice($names, 0, 5)).($total > 5 ? ' and '.($total - 5).' more' : '').'.', 'A call today can still make the difference.'], button: 'See who is waiting', link: url('/enquiries?show=late'), key: 'leads.late'));
    }

    public function given(User $to, Lead $lead, User $by): void
    {
        $this->write($to, "lead.{$lead->id}.given.".now()->timestamp, $lead->link(), new Letter("{$by->firstName()} gave you {$this->a($lead)}: {$lead->name}", "{$lead->name} is yours now", $to->firstName(), [$lead->about], button: "Open the {$lead->word()}", link: url($lead->link()), key: 'leads.given'));
    }

    public function reminder(User $user, Lead $lead): void
    {
        $this->write($user, "lead.{$lead->id}.reminder.{$lead->remind_at?->timestamp}", $lead->link(), new Letter("Reminder: {$lead->name}", $lead->remind_of ?? "Talk to {$lead->name}", $user->firstName(), [$lead->about], button: "Open the {$lead->word()}", link: url($lead->link()), key: 'leads.reminder'));
    }

    private function a(Lead $lead): string
    {
        return $lead->list === 'own' ? 'a lead' : 'an enquiry';
    }

    private function write(User $user, string $key, string $link, Letter $letter): void
    {
        $this->notifier->tell($user, new Alert(AlertKind::Lead, $key, $letter->subject, $letter->lines[0] ?? null, $link, $letter));
    }
}
