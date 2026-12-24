<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Splits one file into listings, and starts the lane of each agency in it. */
final class ReadMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public readonly string $messageId)
    {
        $this->onQueue('feeds');
    }

    public function handle(ReaXml $reader): void
    {
        $message = Message::query()->findOrFail($this->messageId);

        if ($message->status === 'done') {
            return;
        }

        try {
            $listings = $reader->read((string) gzdecode((string) Storage::disk('local')->get($message->path)));
        } catch (RuntimeException $problem) {
            $message->update(['status' => 'failed', 'error' => mb_substr($problem->getMessage(), 0, 300), 'read_at' => now()]);

            return;
        }

        $connections = Connection::query()->whereIn('code', array_unique(array_column($listings, 'code')))->get()->keyBy('code');

        DB::transaction(function () use ($message, $listings, $connections): void {
            foreach ($listings as $one) {
                $connection = $connections->get($one['code']);
                // A private link may only bring its own agency's listings.
                $allowed = $connection !== null && $connection->is_on && ($message->connection_id === null || $message->connection_id === $connection->id);
                Item::query()->create([...$one, 'message_id' => $message->id, 'connection_id' => $allowed ? $connection->id : null, 'status' => $allowed ? 'waiting' : 'nobody']);
            }

            Connection::query()->whereKey($connections->pluck('id'))->update(['last_received_at' => now()]);
            $message->update(['status' => 'done', 'listings' => count($listings), 'read_at' => now()]);
        });

        foreach ($connections as $connection) {
            RunLane::dispatch($connection->id);
        }
    }

    public function failed(?Throwable $error): void
    {
        Message::query()->whereKey($this->messageId)->update(['status' => 'failed', 'error' => 'We could not read this file. We tried 3 times.']);
    }
}
