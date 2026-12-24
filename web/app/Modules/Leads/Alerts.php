<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Features\Features;

/** Emails and texts about leads. The details of a person go only to the one who gets the lead. */
final class Alerts
{
    public function __construct(private readonly Messenger $messenger, private readonly Features $features) {}

    public function came(Lead $lead, Target $target, bool $isNew): void
    {
        $user = $target->tell === null ? null : User::query()->whereKey($target->tell)->first();

        if ($user !== null) {
            $wants = array_map(fn (string $one): string => AskController::WANTS[$one] ?? $one, $lead->wants);
            $lines = array_values(array_filter([$lead->about, implode(', ', array_filter([$lead->phone, $lead->email])), $wants === [] ? null : 'Wants: '.implode(', ', $wants), $lead->message]));
            $this->write($user, new Letter(($isNew ? 'New lead: ' : 'Asked again: ').$lead->name, $isNew ? "{$lead->name} is waiting for you" : "{$lead->name} asked again", $user->firstName(), $lines, button: 'Open the lead', link: url("/leads/{$lead->id}"), note: 'Whoever answers first is often the one who gets the job.', replyTo: $lead->email));

            if ($user->phone_verified_at !== null && $user->phone !== null && $this->messenger->canText() && $this->features->enabled('leads.texts', $user)) {
                $this->messenger->text($user->phone, "New lead on Social Real Estate: {$lead->name}, {$lead->phone}. ".url("/leads/{$lead->id}"));
            }
        }

        // The words they wrote are not repeated, so this form cannot be used to send someone else a message.
        $isNew && $lead->email !== null && $this->messenger->canEmail() && $this->messenger->email($lead->email, new Letter("We sent your details to {$target->to}", 'Your question is on its way', 'there', ["We sent it to {$target->to}, and to nobody else.", "It was about: {$lead->about}", 'They will answer you directly.'], note: 'Was this not you? Then you can ignore this email.'));
    }

    /** @param list<string> $names */
    public function late(User $user, int $total, array $names): void
    {
        $words = $total === 1 ? '1 person is' : "{$total} people are";
        $this->write($user, new Letter("{$words} still waiting for your answer", "{$words} waiting", $user->firstName(), [implode(', ', array_slice($names, 0, 5)).($total > 5 ? ' and '.($total - 5).' more' : '').'.', 'A call today can still make the difference.'], button: 'See who is waiting', link: url('/leads?show=late')));
    }

    public function given(User $to, Lead $lead, User $by): void
    {
        $this->write($to, new Letter("{$by->firstName()} gave you a lead: {$lead->name}", "{$lead->name} is yours now", $to->firstName(), [$lead->about], button: 'Open the lead', link: url("/leads/{$lead->id}")));
    }

    public function reminder(User $user, Lead $lead): void
    {
        $this->write($user, new Letter("Reminder: {$lead->name}", $lead->remind_of ?? "Talk to {$lead->name}", $user->firstName(), [$lead->about], button: 'Open the lead', link: url("/leads/{$lead->id}")));
    }

    private function write(User $user, Letter $letter): void
    {
        $this->messenger->canEmail() && $this->messenger->email($user->email, $letter);
    }
}
