<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** "Connect Soldly": the person signs in to Soldly, says yes, and comes back here. */
final class SoldlyController
{
    /** Soldly allows one full reading every 5 minutes. */
    private const WAIT = 5;

    public function __construct(private readonly Desk $desk, private readonly Soldly $soldly, private readonly Audit $audit) {}

    public function start(#[CurrentUser] User $user, Request $request): HttpResponse
    {
        abort_unless($this->desk->mayManage($user) && $this->soldly->isReady(), 403);
        abort_if($this->stopped($user), 422, 'We paused this one. Please contact us.');
        $who = $this->desk->runsAgency() ? 'agency' : 'agent';
        $going = ['state' => Str::random(40), 'verifier' => Str::random(64), 'who' => $who, 'agency' => $this->desk->agency(), 'until' => now()->addMinutes(20)->getTimestamp()];
        $request->session()->put('soldly', $going);

        return Inertia::location($this->soldly->door($going['state'], $going['verifier'], $who));
    }

    public function back(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $going = $request->session()->pull('soldly');

        // Only the browser that went to Soldly may come back, in the same role.
        if (! is_array($going) || ! hash_equals($going['state'], (string) $request->query('state')) || $going['until'] < now()->getTimestamp() || $going['agency'] !== $this->desk->agency() || $going['who'] !== ($this->desk->runsAgency() ? 'agency' : 'agent') || ! $this->desk->mayManage($user) || $this->stopped($user)) {
            return $this->stop('That took too long, or began in another window. Please press Connect again.');
        }

        if (! is_string($request->query('code'))) {
            return $this->stop('Soldly is not connected. You can try again at any time.');
        }

        try {
            $answer = $this->soldly->open((string) $request->query('code'), $going['verifier']);
        } catch (SoldlyProblem) {
            return $this->stop('Soldly did not confirm the connection. Please try again.');
        }

        if (! is_scalar($answer['connection_id'] ?? null) || ($answer['type'] ?? null) !== $going['who']) {
            return $this->stop($going['who'] === 'agency' ? 'Soldly connected one agent, not the agency. Ask your principal to connect it.' : 'Soldly connected the whole agency, not you alone. Please try again.');
        }

        $connection = $this->keep($user, $answer);
        PullSoldly::dispatch($connection->id, true);

        return redirect('/crm')->with('message', 'Soldly is connected. Your homes are on the way.');
    }

    /** Reads everything again. */
    public function sync(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $account = $this->account($this->desk->find($id, $user));
        $ready = $account->full_at?->addMinutes(self::WAIT);

        if ($ready !== null && $ready->isFuture()) {
            $minutes = (int) ceil(now()->diffInSeconds($ready) / 60);

            return back()->with('message', "We read everything a moment ago. You can do it again in {$minutes} ".Str::plural('minute', $minutes).'.');
        }

        PullSoldly::dispatch($account->connection_id, true);

        return back()->with('message', 'We are reading all your homes from Soldly now.');
    }

    public function leave(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        $account = $this->account($connection);

        if ($account->state !== 'ended') {
            // If Soldly does not answer, we still forget the keys here.
            rescue(fn () => $this->soldly->revoke($account), report: false);
            $account->end();
        }

        $connection->is_on && $connection->pause('agency');
        $this->audit->record('feed.disconnected', "agency:{$connection->agency_id}", after: ['crm' => 'soldly']);

        return back()->with('message', 'Soldly is disconnected. Your homes stay as they are.');
    }

    /** SRE paused it, so connecting again may not start it. */
    private function stopped(User $user): bool
    {
        return Connection::query()->where(['agency_id' => $this->desk->agency(), 'crm' => Crm::Soldly->value, 'user_id' => $this->desk->owner($user), 'is_on' => false, 'paused_by' => 'sre'])->exists();
    }

    /** @param array<string, mixed> $answer */
    private function keep(User $user, array $answer): Connection
    {
        return DB::transaction(function () use ($user, $answer): Connection {
            $agency = $this->desk->agency();
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["feeds.connect.{$agency}"]);
            $links = Connection::query()->where(['agency_id' => $agency, 'crm' => Crm::Soldly->value, 'user_id' => $this->desk->owner($user)])->get();
            $known = SoldlyAccount::query()->whereIn('connection_id', $links->pluck('id'))->first();
            $connection = $known === null ? null : $links->firstWhere('id', $known->connection_id);

            if ($connection === null) {
                $connection = Connection::query()->create(['agency_id' => $agency, 'user_id' => $this->desk->owner($user), 'crm' => Crm::Soldly, 'code' => Connection::newCode()]);

                // The private address gave homes other numbers. That link steps back, and its homes follow this one by their address.
                foreach ($links as $old) {
                    $old->update(['is_on' => false, 'paused_by' => 'replaced', 'collect_from' => null, 'alert' => null, 'alert_at' => null, 'collect_problem' => null]);
                }
            }

            $connection->update(['is_on' => true, 'paused_by' => null, 'collect_problem' => null, 'collect_fails' => 0, 'alert' => null, 'alert_at' => null]);
            SoldlyAccount::query()->updateOrCreate(['connection_id' => $connection->id], [
                ...Soldly::kept($answer), 'user_id' => $user->id, 'remote_id' => mb_substr((string) $answer['connection_id'], 0, 80), 'name' => is_string($answer['agency_name'] ?? null) ? mb_substr($answer['agency_name'], 0, 150) : null,
                'cursor' => null, 'state' => 'ok', 'tries' => 0, 'told_at' => null, 'good_at' => now(), 'full_at' => null, 'next_at' => now()->addMinutes(2),
            ]);
            $this->audit->record('feed.connected', "agency:{$agency}", after: ['crm' => 'soldly', 'account' => $answer['agency_name'] ?? null, 'for' => $answer['type']]);

            return $connection;
        });
    }

    private function account(Connection $connection): SoldlyAccount
    {
        return SoldlyAccount::query()->findOrFail($connection->id);
    }

    private function stop(string $words): RedirectResponse
    {
        return redirect('/crm')->withErrors(['soldly' => $words]);
    }
}
