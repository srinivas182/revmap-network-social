<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Integrations\Contracts\Credentials;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

/**
 * Sends through Brevo when Admin has switched it on. Until then it uses the
 * server's own mail settings, so development and first set-up keep working.
 */
final class PlatformTransport extends AbstractTransport
{
    public function __construct(
        private readonly Credentials $credentials,
        private readonly Settings $settings,
        private readonly MessageLog $log,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        $email = MessageConverter::toEmail($original instanceof Message ? $original : throw new LogicException('Unknown kind of email.'));
        $to = $email->getTo()[0]->getAddress();
        $keys = $this->credentials->for('brevo');

        try {
            $keys === null ? $this->sendByServer($email) : $this->sendByBrevo($email, $keys['api_key']);
        } catch (Throwable $error) {
            $this->log->add('email', $to, (string) $email->getSubject(), 'failed', $error->getMessage());

            throw $error;
        }

        $this->log->add('email', $to, (string) $email->getSubject(), 'sent');
    }

    private function sendByBrevo(Email $email, string $key): void
    {
        Http::timeout(15)->withHeaders(['api-key' => $key])->post('https://api.brevo.com/v3/smtp/email', [
            'sender' => ['name' => $this->settings->get('messages.company'), 'email' => $this->settings->get('messages.sender-email')],
            'to' => array_map(fn ($to): array => ['email' => $to->getAddress()], $email->getTo()),
            'subject' => $email->getSubject(),
            'htmlContent' => $email->getHtmlBody(),
            'textContent' => $email->getTextBody() ?? strip_tags((string) $email->getHtmlBody()),
        ])->throw();
    }

    private function sendByServer(Email $email): void
    {
        Mail::createSymfonyTransport(config('mail.mailers.'.config('mail.server_mailer')))->send($email);
    }

    public function __toString(): string
    {
        return 'platform';
    }
}
