<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Listings\Contracts\AgencyListings;
use Carbon\CarbonImmutable;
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

    public function handle(ReaXml $reader, SoldlyHomes $soldly, AgencyListings $homes): void
    {
        $message = Message::query()->findOrFail($this->messageId);

        if ($message->status === 'done') {
            return;
        }

        try {
            $body = (string) gzdecode((string) Storage::disk('local')->get($message->path));
            $listings = str_starts_with($message->way, 'soldly') ? $soldly->read($body, (string) Connection::query()->whereKey($message->connection_id)->value('code')) : $reader->read($body);
        } catch (RuntimeException $problem) {
            $message->update(['status' => 'failed', 'error' => mb_substr($problem->getMessage(), 0, 300), 'read_at' => now()]);

            return;
        }

        if ($message->way === 'soldly' && $message->connection_id !== null) {
            $listings = $this->changed($message->connection_id, $listings);
        }

        if (in_array($message->way, ['collected', 'soldly-all'], true) && $message->connection_id !== null) {
            $sender = Connection::query()->find($message->connection_id);
            // The file holds every home, so one that is not in it has gone from the CRM. We say so, and never remove it.
            $sender === null || $sender->update(['compared' => ['at' => now()->toIso8601String(), 'state' => 'done', 'missing' => [], 'extra' => $this->gone($sender, $listings, $homes)]]);
            $listings = $this->changed($message->connection_id, $listings);
        }

        $connections = Connection::query()->whereIn('code', array_unique(array_column($listings, 'code')))->get()->keyBy('code');

        $sender = $message->connection_id === null ? null : Connection::query()->find($message->connection_id);
        $reached = collect($sender === null ? $connections->values() : [$sender]);

        DB::transaction(function () use ($message, $listings, $connections, $sender, $reached): void {
            foreach ($listings as $one) {
                $owner = $connections->get($one['code']);
                // A private link proves who sent it, so any code is fine unless it belongs to another agency.
                $connection = $sender === null ? $owner : ($owner === null || $owner->id === $sender->id ? $sender : null);
                $allowed = $connection !== null && $connection->is_on;
                Item::query()->create([...$one, 'message_id' => $message->id, 'connection_id' => $allowed ? $connection->id : null, 'status' => $allowed ? 'waiting' : 'nobody']);
            }

            Connection::query()->whereKey($reached->pluck('id'))->update(['last_received_at' => now()]);
            Connection::query()->whereKey($reached->pluck('id'))->whereNull('first_received_at')->update(['first_received_at' => now()]);
            $message->update(['status' => 'done', 'listings' => count($listings), 'read_at' => now()]);
        });

        foreach ($reached as $connection) {
            RunLane::dispatch($connection->id);
        }
    }

    /**
     * @param  list<array{code: string, external_id: string, modified_at: CarbonImmutable, payload: array<string, mixed>}>  $listings
     * @return list<array{id: string, address: string}>
     */
    private function gone(Connection $connection, array $listings, AgencyListings $homes): array
    {
        $gone = array_diff_key($homes->active($connection->agency_id, $connection->source()), array_flip(array_column($listings, 'external_id')));

        return array_map(fn (string|int $id, string $address): array => ['id' => (string) $id, 'address' => $address], array_keys(array_slice($gone, 0, 50, true)), array_slice($gone, 0, 50));
    }

    /**
     * A full file repeats every home. Only those that differ from last time go on.
     *
     * @param  list<array{code: string, external_id: string, modified_at: CarbonImmutable, payload: array<string, mixed>}>  $listings
     * @return list<array{code: string, external_id: string, modified_at: CarbonImmutable, payload: array<string, mixed>}>
     */
    private function changed(int $connectionId, array $listings): array
    {
        $last = Item::query()->toBase()->where('connection_id', $connectionId)->where('status', '!=', 'failed')->selectRaw("distinct on (external_id) external_id, payload->>'hash' as hash")->orderBy('external_id')->orderByDesc('id')->pluck('hash', 'external_id');

        return array_values(array_filter($listings, fn (array $one): bool => ($last[$one['external_id']] ?? null) !== $one['payload']['hash']));
    }

    public function failed(?Throwable $error): void
    {
        Message::query()->whereKey($this->messageId)->update(['status' => 'failed', 'error' => 'We could not read this file. We tried 3 times.']);
    }
}
