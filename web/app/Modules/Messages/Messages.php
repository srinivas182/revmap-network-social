<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use Illuminate\Support\Facades\Mail;

final class Messages implements Messenger
{
    public function __construct(private readonly Credentials $credentials, private readonly GroupAccounts $groups) {}

    public function email(string $address, Letter $letter): void
    {
        if (str_ends_with($address, '@groups.invalid')) {
            $account = User::query()->where('email', $address)->first();

            foreach ($account === null ? [] : $this->groups->managers($account->id) as $one) {
                Mail::to($one->email)->queue(new LetterMail($letter->for($one->firstName(), 'Open your group', url('/group'))));
            }

            return;
        }

        // Sample people on a test server have a made-up address. A real email service would count each as a failure.
        if (config('app.env') === 'staging' && $this->credentials->for('brevo') !== null && preg_match('/[@.](test|example|invalid)$/i', $address) === 1) {
            return;
        }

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
