<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\Letter;
use App\Platform\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Kept encrypted in the queue, because it may hold a sign-in code. */
final class LetterMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [5, 30, 120];

    /**
     * @param  list<array<string, mixed>>|null  $blocks  an email that HQ wrote or tries out; without it, the saved words or the usual ones
     */
    public function __construct(public readonly Letter $letter, public readonly ?array $blocks = null, public readonly ?string $words = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->filledSubject(), replyTo: $this->letter->replyTo === null ? [] : [new Address($this->letter->replyTo)]);
    }

    private function filledSubject(): string
    {
        $edition = $this->blocks === null ? Editions::for($this->letter) : ['subject' => $this->words ?? $this->letter->subject];
        $subject = $edition === null ? $this->letter->subject : Blocks::fill($edition['subject'], $this->letter, (string) app(Settings::class)->get('messages.company'));

        // One line only, whatever a name brings with it.
        return trim((string) preg_replace('/\s+/', ' ', $subject));
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $calendar = $this->letter->calendar;

        return $calendar === null ? [] : [Attachment::fromData(fn (): string => $calendar['text'], 'visit.ics')->withMime("text/calendar; charset=utf-8; method={$calendar['method']}")];
    }

    public function content(): Content
    {
        $settings = app(Settings::class);
        $blocks = $this->blocks ?? (Editions::for($this->letter)['blocks'] ?? null);
        $company = (string) $settings->get('messages.company');
        // The line that a mailbox shows after the subject.
        $words = array_values(array_filter($blocks ?? [], fn (array $one): bool => in_array($one['type'], ['text', 'box'], true) && ! str_starts_with((string) ($one['text'] ?? ''), 'Hi {first}')));
        $glance = $this->letter->lines[0] ?? ($words === [] ? $this->letter->title : mb_substr(Blocks::plain(Blocks::fill((string) $words[0]['text'], $this->letter, $company)), 0, 140));

        return new Content(view: 'mail.letter', text: 'mail.letter-text', with: [
            'letter' => $this->letter,
            'blocks' => $blocks,
            'subject' => $this->filledSubject(),
            'glance' => $glance,
            'company' => $company,
            'address' => (string) $settings->get('messages.address'),
            'support' => $settings->get('messages.support-email'),
        ]);
    }
}
