<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Listings\Contracts\AgencyListings;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Sets what the CRM has beside what we show. It reports. It never removes a home by itself. */
final class CompareHomes implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const SHOW = 50;

    public int $tries = 3;

    public int $timeout = 280;

    public int $uniqueFor = 600;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $connectionId)
    {
        $this->onQueue('feeds');
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(EagleAccount $eagle, AgencyListings $listings): void
    {
        $connection = Connection::query()->find($this->connectionId);

        if ($connection === null || ! self::possible($connection, $eagle)) {
            return;
        }

        $theirs = $eagle->current((string) $connection->account);
        $ours = $listings->active($connection->agency_id, $connection->source());

        // Not one number in common means the two lists use different numbers, not that every home is wrong.
        $state = $theirs !== [] && $ours !== [] && array_intersect_key($theirs, $ours) === [] ? 'unlike' : 'done';

        $this->save($connection, $state, $state === 'done' ? array_diff_key($theirs, $ours) : [], $state === 'done' ? array_diff_key($ours, $theirs) : []);
    }

    public function failed(?Throwable $error): void
    {
        $connection = Connection::query()->find($this->connectionId);
        $connection === null || $this->save($connection, 'failed', [], []);
    }

    public static function possible(Connection $connection, EagleAccount $eagle): bool
    {
        return $connection->is_on && $connection->crm === Crm::Eagle && $connection->account !== null && $eagle->isReady();
    }

    /**
     * @param  array<string, string>  $missing
     * @param  array<string, string>  $extra
     */
    private function save(Connection $connection, string $state, array $missing, array $extra): void
    {
        $list = fn (array $homes): array => array_map(fn (string|int $id, string $address): array => ['id' => (string) $id, 'address' => $address], array_keys(array_slice($homes, 0, self::SHOW, true)), array_slice($homes, 0, self::SHOW));

        $connection->update(['compared' => ['at' => now()->toIso8601String(), 'state' => $state, 'missing' => $list($missing), 'extra' => $list($extra)]]);
    }
}
