<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

/** The words of one email. The design is added when it is sent. */
final readonly class Letter
{
    /**
     * @param  list<string>  $lines
     * @param  list<array{title: string, text: string, link: string, photo?: string|null}>  $items  such as homes
     * @param  string|null  $stop  one press stops this kind of email; needed on every email that is not about the account
     * @param  array{text: string, method: string}|null  $calendar  an entry that calendars add, move or take away by themselves
     * @param  array{look: string, closing: string, name: string, title: string, line: string|null, phone: string|null, email: string, address: string|null, calendar: string|null, photo: string|null, logo: string|null, colour: string, agency: string|null, links: array<string, string>}|null  $signature  of the person who wrote it
     * @param  string|null  $key  which email of the platform this is, such as leads.new, so HQ can change its words
     * @param  array{from: string, company: string, abn: string|null, logo: string|null, colour: string, own: string|null, stopNow: string|null, pixel: string|null}|null  $house  the look and name of an agency or person who sends it, in place of ours
     * @param  string|null  $replyTo  where an answer goes, instead of to SRE
     */
    public function __construct(
        public string $subject,
        public string $title,
        public string $firstName,
        public array $lines,
        public ?string $code = null,
        public ?string $button = null,
        public ?string $link = null,
        public ?string $note = null,
        public array $items = [],
        public ?string $stop = null,
        public ?string $replyTo = null,
        public ?array $calendar = null,
        public ?array $signature = null,
        public ?string $key = null,
        public ?array $house = null,
    ) {}

    /** The same letter for one of several people, with a button that works for them. */
    public function for(string $firstName, string $button, string $link): self
    {
        return new self($this->subject, $this->title, $firstName, $this->lines, $this->code, $button, $link, $this->note, $this->items, $this->stop, $this->replyTo, $this->calendar, $this->signature, $this->key, $this->house);
    }
}
