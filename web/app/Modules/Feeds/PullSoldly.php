<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

/** Brings one account up to date: everything the first time and on Sync now, after that only what changed. */
final class PullSoldly implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Minutes before we ask again after no answer. Then it is every 15 minutes, as always. */
    private const AGAIN = [1, 2, 4, 8];

    private const EVERY = 15;

    private const MOST_PAGES = 200;

    public int $tries = 0;

    public int $timeout = 280;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $connectionId, public readonly bool $all = false)
    {
        $this->onQueue('feeds');
    }

    public function uniqueId(): string
    {
        return $this->connectionId.($this->all ? '-all' : '');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("soldly-{$this->connectionId}"))->releaseAfter(5)->expireAfter(300)];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(20);
    }

    public function handle(Soldly $soldly, Inbox $inbox): void
    {
        $account = SoldlyAccount::query()->find($this->connectionId);
        $connection = Connection::query()->find($this->connectionId);

        if ($account === null || $connection === null || ! $connection->is_on || $account->state === 'ended') {
            return;
        }

        // Another worker may be slow. The next look is planned before this one starts.
        $account->update(['next_at' => now()->addMinutes(self::EVERY)]);

        try {
            try {
                $this->all || $account->cursor === null ? $this->everything($account, $connection, $soldly, $inbox) : $this->changes($account, $connection, $soldly, $inbox);
            } catch (SoldlyProblem $problem) {
                // The marker is over 30 days old, so we read everything again.
                $problem->kind === SoldlyProblem::EXPIRED ? $this->everything($account, $connection, $soldly, $inbox) : throw $problem;
            }

            $account->update(['state' => 'ok', 'tries' => 0, 'good_at' => now(), 'told_at' => null]);
            $connection->update(['collected_at' => now(), 'last_received_at' => now(), 'first_received_at' => $connection->first_received_at ?? now(), 'collect_problem' => null, 'collect_fails' => 0]);
            ReportToSoldly::dispatch($connection->id)->delay(20);
        } catch (SoldlyProblem $problem) {
            $this->problem($problem, $account->refresh(), $connection);
        }
    }

    private function everything(SoldlyAccount $account, Connection $connection, Soldly $soldly, Inbox $inbox): void
    {
        // The marker comes first, so a change made while we read is not missed.
        $cursor = $this->newest($account, $soldly);
        $agents = $this->agents($account, $soldly);
        [$homes, $page] = [[], ''];

        for ($n = 0; $n < self::MOST_PAGES; $n++) {
            $answer = $soldly->get($account, 'listings', ['status' => 'all', 'limit' => 100, ...($page === '' ? [] : ['cursor' => $page])]) ?? [];
            array_push($homes, ...array_map(fn (array $home): array => $this->named($home, $agents), array_values((array) ($answer['data'] ?? []))));
            $page = (string) ($answer['next_cursor'] ?? '');

            if ($page === '') {
                break;
            }
        }

        $page === '' || throw new SoldlyProblem(SoldlyProblem::DOWN, 'Soldly gave more pages than we expected.');
        DB::transaction(function () use ($account, $connection, $inbox, $homes, $cursor): void {
            $inbox->take((string) json_encode($homes), 'soldly-all', null, $connection);
            $account->update(['cursor' => $cursor, 'full_at' => now()]);
        });
    }

    private function changes(SoldlyAccount $account, Connection $connection, Soldly $soldly, Inbox $inbox): void
    {
        $agents = null;

        do {
            $answer = $soldly->get($account, 'changes', ['since' => (string) $account->cursor, 'resource' => 'listing', 'limit' => 100]) ?? [];
            $ids = array_unique(array_filter(array_map(fn (array $one): string => (string) ($one['id'] ?? ''), (array) ($answer['data'] ?? []))));
            $homes = [];

            foreach ($ids as $id) {
                $home = $soldly->get($account, 'listings/'.rawurlencode($id))['data'] ?? null;

                if (is_array($home)) {
                    $homes[] = $this->named($home, $agents ??= $this->agents($account, $soldly));
                }
            }

            DB::transaction(function () use ($account, $connection, $inbox, $homes, $answer): void {
                $homes === [] || $inbox->take((string) json_encode($homes), 'soldly', null, $connection);
                $account->update(['cursor' => (string) ($answer['next_cursor'] ?? $account->cursor)]);
            });
        } while (($answer['more'] ?? false) === true);
    }

    private function newest(SoldlyAccount $account, Soldly $soldly): string
    {
        $cursor = $account->cursor ?? '0';

        do {
            try {
                $answer = $soldly->get($account, 'changes', ['since' => $cursor, 'resource' => 'listing', 'limit' => 500]) ?? [];
            } catch (SoldlyProblem $problem) {
                $problem->kind === SoldlyProblem::EXPIRED && $cursor !== '0' ? $answer = ['next_cursor' => '0', 'more' => true] : throw $problem;
            }

            $cursor = (string) ($answer['next_cursor'] ?? $cursor);
        } while (($answer['more'] ?? false) === true);

        return $cursor;
    }

    /** @return array<string, string> Soldly's name for the agent => email, which is how we know them here */
    private function agents(SoldlyAccount $account, Soldly $soldly): array
    {
        return collect((array) ($soldly->get($account, 'agents')['data'] ?? []))->filter(fn (mixed $one): bool => is_array($one) && isset($one['id'], $one['email']))->mapWithKeys(fn (array $one): array => [(string) $one['id'] => (string) $one['email']])->all();
    }

    /**
     * @param  array<string, mixed>  $home
     * @param  array<string, string>  $agents
     * @return array<string, mixed>
     */
    private function named(array $home, array $agents): array
    {
        if (isset($home['agents'][0]['id'], $agents[$home['agents'][0]['id']])) {
            $home['agents'][0]['email'] ??= $agents[$home['agents'][0]['id']];
        }

        return $home;
    }

    private function problem(SoldlyProblem $problem, SoldlyAccount $account, Connection $connection): void
    {
        if ($problem->kind === SoldlyProblem::BUSY) {
            $account->update(['next_at' => now()->addSeconds($problem->wait)]);

            return;
        }

        if ($problem->kind === SoldlyProblem::ENDED) {
            $account->end();
            SoldlyLetter::ended($account, $connection);

            return;
        }

        if ($problem->kind === SoldlyProblem::PAUSED) {
            $account->update(['state' => 'paused']);
            $connection->update(['collect_problem' => 'Soldly has paused this agency\'s account. Your homes here stay as they are.']);

            return;
        }

        report($problem);
        $wait = self::AGAIN[$account->tries] ?? self::EVERY;
        $long = $account->good_at?->lt(now()->subMinutes(45)) ?? false;
        $account->update(['state' => 'trouble', 'tries' => $account->tries + 1, 'next_at' => now()->addMinutes($wait)]);
        // From 3, SRE's own team hears of it too.
        $connection->update(['collect_problem' => $long ? 'We can\'t reach Soldly. We keep trying.' : 'Soldly did not answer. We are trying again.', 'collect_fails' => $long ? 3 : 1]);
        $long && SoldlyLetter::lost($account, $connection);
    }
}
