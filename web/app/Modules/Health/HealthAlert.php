<?php

declare(strict_types=1);

namespace App\Modules\Health;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class HealthAlert extends Mailable
{
    public function __construct(
        public readonly HealthSample $sample,
        public readonly bool $recovered,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->recovered ? 'Working again: Social Real Estate' : 'Needs attention: Social Real Estate');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.health-alert');
    }
}
