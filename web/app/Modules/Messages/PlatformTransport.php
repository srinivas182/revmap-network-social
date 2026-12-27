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
use Symfony\Component\Mime\Part\DataPart;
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
            $keys === null || self::isMadeUp($to) ? $this->sendByServer($email) : $this->sendByBrevo($email, $keys['api_key']);
        } catch (Throwable $error) {
            $this->log->add('email', $to, (string) $email->getSubject(), 'failed', $error->getMessage());

            throw $error;
        }

        $this->log->add('email', $to, (string) $email->getSubject(), 'sent');
    }

    /**
     * Sample people on a test server have a made-up address. Brevo would count each as a failure, so those emails go to
     * the mailbox of the test server, where the team reads them.
     */
    private static function isMadeUp(string $address): bool
    {
        return config('app.env') === 'staging' && preg_match('/[@.](test|example|invalid)$/i', $address) === 1;
    }

    private function sendByBrevo(Email $email, string $key): void
    {
        $from = $email->getFrom()[0] ?? null;
        // An answer goes to the person who wrote, a visit goes into the calendar, and one press in the mailbox stops a campaign.
        $answers = array_map(fn ($to): array => ['email' => $to->getAddress()], $email->getReplyTo());
        $files = array_values(array_map(fn (DataPart $file): array => ['name' => $file->getFilename() ?? 'file', 'content' => base64_encode($file->getBody())], array_filter($email->getAttachments(), fn (DataPart $file): bool => $file->getBody() !== '')));
        $headers = array_filter(array_combine($names = ['List-Unsubscribe', 'List-Unsubscribe-Post', 'Auto-Submitted'], array_map(fn (string $name): ?string => $email->getHeaders()->get($name)?->getBodyAsString(), $names)));

        Http::timeout(15)->withHeaders(['api-key' => $key])->post('https://api.brevo.com/v3/smtp/email', [
            // The address stays ours, because only ours is proved to the mailboxes. The name may be of an agency.
            'sender' => ['name' => $from !== null && $from->getName() !== '' && $from->getName() !== config('mail.from.name') ? $from->getName() : $this->settings->get('messages.company'), 'email' => $this->settings->get('messages.sender-email')],
            ...($answers === [] ? [] : ['replyTo' => $answers[0]]), ...($files === [] ? [] : ['attachment' => $files]), ...($headers === [] ? [] : ['headers' => $headers]),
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
