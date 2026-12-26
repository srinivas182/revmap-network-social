<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Listings\Contracts\IncomingListing;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\People\Contracts\AgencyDirectory;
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

    public function handle(ListingIntake $intake, Answers $answers, AgencyDirectory $directory, Caution $caution): void
    {
        $connection = Connection::query()->find($this->connectionId);

        if ($connection === null || ! $connection->is_on) {
            return;
        }

        // An agent who has left the agency no longer brings homes to it.
        if ($connection->user_id !== null && ! isset($directory->team($connection->agency_id)[$connection->user_id])) {
            $connection->pause('sre');

            return;
        }

        $running = array_values(Connection::query()->where(['agency_id' => $connection->agency_id, 'is_on' => true])->whereKeyNot($connection->id)->get()->map(fn (Connection $one): string => $one->source())->all());
        $waiting = fn () => Item::query()->where(['connection_id' => $connection->id, 'status' => 'waiting']);
        // Everything that waits is looked at before the first one changes a home.
        $waiting()->whereNull('is_risky')->chunkById(500, fn ($some) => $caution->look($connection, $some));
        $items = $waiting()->orderBy('modified_at')->orderBy('id')->limit(self::BATCH)->get();

        foreach ($items as $item) {
            $this->apply($item, $connection, $running, $intake, $answers);
        }

        if ($items->isNotEmpty()) {
            $connection->update(['last_applied_at' => now()]);
        }

        if ($items->count() === self::BATCH || $items->contains(fn (Item $item): bool => $item->status === 'waiting')) {
            self::dispatch($connection->id)->delay($items->count() === self::BATCH ? 0 : 30);
        }
    }

    /** @param list<string> $running */
    private function apply(Item $item, Connection $connection, array $running, ListingIntake $intake, Answers $answers): void
    {
        try {
            $ready = $answers->use($connection, $item);
            $done = $intake->receive(new IncomingListing(
                $connection->agency_id, $item->external_id, $item->modified_at, $ready['hash'],
                $ready['fields'], $item->payload['media'], $item->payload['visits'], $ready['notes'], $ready['hold'], $connection->source(), $running, $connection->user_id,
            ));
            in_array($done['result'], ['older', 'unknown', 'twin'], true) || $answers->link($connection, $item, $ready['questions']);
            $item->update(['status' => $done['result'], 'listing_id' => $done['id'], 'done_at' => now(), 'error' => null]);
        } catch (Throwable $error) {
            report($error);
            $item->update(['tries' => $item->tries + 1, 'status' => $item->tries + 1 >= self::TRIES ? 'failed' : 'waiting', 'error' => mb_substr($error->getMessage(), 0, 300)]);
        }
    }
}
