<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Listings\Contracts\AgencyListings;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Tells Soldly how each home stands here, so the agency sees it on both sides. Each change is said once. */
final class ReportToSoldly implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const AT_ONCE = 100;

    public int $tries = 1;

    public int $timeout = 250;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $connectionId)
    {
        $this->onQueue('feeds');
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(Soldly $soldly, AgencyListings $homes): void
    {
        $account = SoldlyAccount::query()->find($this->connectionId);
        $connection = Connection::query()->find($this->connectionId);

        if ($account === null || $connection === null || ! $connection->is_on || $account->state !== 'ok') {
            return;
        }

        $said = DB::table('feed_soldly_reports')->where('connection_id', $connection->id)->pluck('said', 'external_id');
        $sent = 0;

        foreach ($homes->standing($connection->agency_id, $connection->source()) as $id => $now) {
            $body = array_filter(['status' => $now['status'], 'reason' => $now['reason'], 'ad_url' => $now['link']], fn (?string $one): bool => $one !== null);
            $mark = hash('sha256', (string) json_encode($body));

            if (($said[$id] ?? null) === $mark) {
                continue;
            }

            if ($sent++ === self::AT_ONCE) {
                self::dispatch($connection->id)->delay(60);

                return;
            }

            try {
                $soldly->post($account, 'listings/'.rawurlencode((string) $id).'/portal-status', $body, substr(hash('sha256', "{$connection->id}|{$id}|{$mark}"), 0, 40));
            } catch (SoldlyProblem) {
                // The next look at Soldly deals with the problem, and starts this again.
                return;
            }

            DB::table('feed_soldly_reports')->upsert(['connection_id' => $connection->id, 'external_id' => (string) $id, 'said' => $mark, 'created_at' => now()], ['connection_id', 'external_id'], ['said', 'created_at']);
        }
    }
}
