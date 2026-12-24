<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Net\OutsideFile;
use App\Platform\Net\RefusedFile;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Fetches one agency's homes from the address it gave us. An unchanged file is not read again. */
final class Collect implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $connectionId)
    {
        $this->onQueue('feeds');
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(OutsideFile $files, Inbox $inbox): void
    {
        $connection = Connection::query()->find($this->connectionId);

        if ($connection?->collect_from === null || ! $connection->is_on) {
            return;
        }

        try {
            self::keep($connection, $files->fetch($connection->collect_from, Inbox::MOST_BYTES), $inbox);
        } catch (RefusedFile) {
            $this->problem($connection, 'This address does not work any more. Please copy it again from your CRM.');
        } catch (Throwable) {
            // The address is a secret, and an HTTP error holds it, so the error itself is not reported.
            $this->problem($connection, 'Your CRM did not answer. We keep trying.');
        }
    }

    public static function keep(Connection $connection, string $body, Inbox $inbox): void
    {
        // The date at the top changes every time, even when no home did.
        $hash = hash('sha256', (string) preg_replace('/(<propertyList\b[^>]*?)\sdate=("[^"]*"|\'[^\']*\')/i', '$1', $body, 1));
        $isNew = $hash !== $connection->collected_hash;
        $connection->update(['collected_at' => now(), 'last_received_at' => now(), 'collected_hash' => $hash, 'collect_problem' => null, 'collect_fails' => 0]);
        $isNew && str_contains($body, '<uniqueID') && $inbox->take($body, 'collected', null, $connection);
    }

    private function problem(Connection $connection, string $words): void
    {
        $connection->update(['collect_problem' => $words, 'collect_fails' => $connection->collect_fails + 1]);
    }
}
