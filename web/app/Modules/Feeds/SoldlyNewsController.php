<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Soldly rings here when something changes. We never read a home from it: it only makes us look at once. */
final class SoldlyNewsController
{
    public function __invoke(Request $request, Soldly $soldly): JsonResponse
    {
        $news = $soldly->news($request->getContent(), (string) $request->header('Soldly-Signature'));
        $id = (string) ($request->header('Soldly-Event-Id') ?: ($news['id'] ?? ''));
        abort_if($news === null || $id === '', 400);

        if (DB::table('feed_soldly_news')->insertOrIgnore(['id' => mb_substr($id, 0, 80), 'created_at' => now()]) === 0) {
            return response()->json(['ok' => true]);
        }

        foreach ($this->accounts($news) as $account) {
            match ($news['type'] ?? '') {
                'connection.revoked' => $this->ended($account),
                'connection.resync_requested' => PullSoldly::dispatch($account->connection_id, true),
                default => str_starts_with((string) ($news['type'] ?? ''), 'listing.') ? PullSoldly::dispatch($account->connection_id) : null,
            };
        }

        return response()->json(['ok' => true]);
    }

    private function ended(SoldlyAccount $account): void
    {
        $account->end();
        $connection = Connection::query()->find($account->connection_id);
        $connection === null || SoldlyLetter::ended($account, $connection);
    }

    /**
     * @param  array<string, mixed>  $news
     * @return Collection<int, SoldlyAccount>
     */
    private function accounts(array $news): Collection
    {
        $accounts = SoldlyAccount::query()->where('state', '!=', 'ended');
        $connection = $news['connection_id'] ?? $news['data']['connection_id'] ?? null;

        if (is_scalar($connection)) {
            return $accounts->where('remote_id', (string) $connection)->get();
        }

        // Without a connection number, the home itself tells us whose it is.
        $home = (string) ($news['data']['listing']['id'] ?? '');

        return $home === '' ? collect() : $accounts->whereIn('connection_id', Item::query()->select('connection_id')->where('external_id', $home)->whereNotNull('connection_id'))->get();
    }
}
