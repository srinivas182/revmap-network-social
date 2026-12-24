<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use Illuminate\Support\Facades\Mail;

final class Messages implements Messenger
{
    public function __construct(private readonly Credentials $credentials) {}

    public function email(string $address, Letter $letter): void
    {
        Mail::to($address)->queue(new LetterMail($letter));
    }

    public function text(string $phone, string $words): void
    {
        SendText::dispatch($phone, $words);
    }

    public function canEmail(): bool
    {
        return $this->credentials->for('brevo') !== null || config('mail.server_mailer') !== 'log';
    }

    public function canText(): bool
    {
        return $this->credentials->for('twilio') !== null;
    }
}
