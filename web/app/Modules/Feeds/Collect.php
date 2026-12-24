<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Net\OutsideFile;
use App\Platform\Net\RefusedFile;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Fetches one agency's homes from the address or the FTP folder it gave us. An unchanged file is not read again. */
final class Collect implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    /** A first visit can find years of files. We stop in time, and go on at the next visit. */
    private const SECONDS = 55;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $connectionId)
    {
        $this->onQueue('feeds');
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(OutsideFile $files, RemoteFolder $folder, Inbox $inbox): void
    {
        $connection = Connection::query()->find($this->connectionId);

        if ($connection === null || ! $connection->is_on || ! $connection->isCollected()) {
            return;
        }

        if ($connection->ftp !== null) {
            try {
                self::folder($connection, FtpLogin::from($connection->ftp), $folder, $inbox);
            } catch (FtpProblem $problem) {
                $this->problem($connection, $problem->getMessage());
            } catch (Throwable) {
                $this->problem($connection, 'The FTP server stopped answering. We keep trying.');
            }

            return;
        }

        try {
            self::keep($connection, $files->fetch((string) $connection->collect_from, Inbox::MOST_BYTES), $inbox);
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

    /** Each file is news about some homes, so they are read in the order they were written. */
    public static function folder(Connection $connection, FtpLogin $login, RemoteFolder $folder, Inbox $inbox): void
    {
        $until = microtime(true) + self::SECONDS;
        $seen = DB::table('feed_ftp_files')->where('connection_id', $connection->id)->pluck('mark', 'name');

        foreach ($folder->files($login) as $file) {
            // A file that is still being written is left for the next visit.
            if (($seen[$file['name']] ?? null) === $file['mark'] || $file['at'] > now()->subSeconds(20)->getTimestamp()) {
                continue;
            }

            if (microtime(true) > $until) {
                break;
            }

            $body = $folder->read($login, $file['name']);
            DB::transaction(function () use ($connection, $file, $body, $inbox): void {
                DB::table('feed_ftp_files')->upsert(['connection_id' => $connection->id, 'name' => $file['name'], 'mark' => $file['mark'], 'read_at' => now()], ['connection_id', 'name'], ['mark', 'read_at']);
                trim($body) === '' || $inbox->take($body, 'ftp', $file['name'], $connection);
            });
        }

        $connection->update(['collected_at' => now(), 'last_received_at' => now(), 'collect_problem' => null, 'collect_fails' => 0]);
    }

    private function problem(Connection $connection, string $words): void
    {
        $connection->update(['collect_problem' => $words, 'collect_fails' => $connection->collect_fails + 1]);
    }
}
