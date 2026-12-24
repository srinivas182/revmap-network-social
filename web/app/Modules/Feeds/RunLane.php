<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Listings\Contracts\IncomingListing;
use App\Modules\Listings\Contracts\ListingIntake;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * One agency's own lane: its listings go in order, one at a time, and never wait
 * for another agency. A listing that fails is tried again; the rest carry on.
 */
final class RunLane implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const BATCH = 50;

    private const TRIES = 3;

    public int $tries = 0;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $connectionId)
    {
        $this->onQueue('feeds');
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->connectionId))->releaseAfter(2)->expireAfter(360)];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(ListingIntake $intake, Answers $answers): void
    {
        $connection = Connection::query()->find($this->connectionId);

        if ($connection === null || ! $connection->is_on) {
            return;
        }

        $items = Item::query()->where(['connection_id' => $connection->id, 'status' => 'waiting'])->orderBy('modified_at')->orderBy('id')->limit(self::BATCH)->get();

        foreach ($items as $item) {
            $this->apply($item, $connection, $intake, $answers);
        }

        if ($items->isNotEmpty()) {
            $connection->update(['last_applied_at' => now()]);
        }

        if ($items->count() === self::BATCH || $items->contains(fn (Item $item): bool => $item->status === 'waiting')) {
            self::dispatch($connection->id)->delay($items->count() === self::BATCH ? 0 : 30);
        }
    }

    private function apply(Item $item, Connection $connection, ListingIntake $intake, Answers $answers): void
    {
        try {
            $ready = $answers->use($connection, $item);
            $done = $intake->receive(new IncomingListing(
                $connection->agency_id, $item->external_id, $item->modified_at, $ready['hash'],
                $ready['fields'], $item->payload['media'], $item->payload['visits'], $ready['notes'], $ready['hold'],
            ));
            in_array($done['result'], ['older', 'unknown'], true) || $answers->link($connection, $item, $ready['questions']);
            $item->update(['status' => $done['result'], 'listing_id' => $done['id'], 'done_at' => now(), 'error' => null]);
        } catch (Throwable $error) {
            report($error);
            $item->update(['tries' => $item->tries + 1, 'status' => $item->tries + 1 >= self::TRIES ? 'failed' : 'waiting', 'error' => mb_substr($error->getMessage(), 0, 300)]);
        }
    }
}
