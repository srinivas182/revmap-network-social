<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

final class SendText implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(private readonly string $phone, private readonly string $words)
    {
        $this->onQueue('letters');
    }

    public function handle(Credentials $credentials, MessageLog $log): void
    {
        $keys = $credentials->for('twilio');

        if ($keys === null) {
            $log->add('text', $this->phone, 'Text', 'failed', 'Twilio is off');

            return;
        }

        $response = Http::asForm()->timeout(15)
            ->withBasicAuth($keys['account_sid'], $keys['auth_token'])
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$keys['account_sid']}/Messages.json", [
                'To' => $this->phone, 'From' => $keys['sender'], 'Body' => $this->words,
            ]);

        // A refused number will be refused again, so only other errors are retried.
        $log->add('text', $this->phone, 'Text', $response->successful() ? 'sent' : 'failed', $response->successful() ? null : "Twilio answered {$response->status()}");
        $response->status() === 400 || $response->throw();
    }
}
