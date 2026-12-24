<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class SendPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public int $user, public string $title, public string $link, public ?string $kind) {}

    public function handle(Push $push, Credentials $credentials, Bell $bell): void
    {
        $lines = $push->lines($this->user);
        $person = User::query()->whereKey($this->user)->first();

        if ($lines === [] || $person === null) {
            return;
        }

        $secret = $credentials->for('expo')['access_token'] ?? null;
        $answer = Http::timeout(15)->acceptJson()->when($secret !== null, fn (PendingRequest $request) => $request->withToken((string) $secret))
            ->post('https://exp.host/--/api/v2/push/send', array_map(fn (string $line): array => ['to' => $line, 'title' => $this->title, 'body' => 'Open the app to see it.', 'data' => ['link' => $this->link, 'kind' => $this->kind], 'badge' => $bell->numbers($person)['alerts'], 'sound' => 'default', 'priority' => 'high', 'channelId' => 'alerts', 'ttl' => 86400], $lines))
            ->throw()->json('data');

        foreach (is_array($answer) ? $answer : [] as $at => $one) {
            // The app was taken off this phone.
            if (($one['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($lines[$at])) {
                DB::table('push_lines')->where('token', $lines[$at])->delete();
            }
        }
    }
}
