<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Notices a stopped feed before the agency does, tells SRE once, and says when it works again. */
final class Watch extends Command
{
    public const WORDS = [
        'never' => 'Nothing has come since it was connected 3 days ago', 'quiet' => 'No updates for longer than is usual for them', 'failing' => 'Updates are not working', 'stuck' => 'Updates are waiting too long',
    ];

    protected $signature = 'feeds:watch';

    protected $description = 'Check that every CRM link is alive';

    public function handle(AgencyDirectory $directory, Settings $settings, Messenger $messenger, Features $features): int
    {
        $busy = Item::query()->toBase()->whereNotNull('connection_id')->where('created_at', '>', now()->subDay())
            ->selectRaw("connection_id, count(*) filter (where status = 'failed' and created_at > now() - interval '1 hour') as failed, count(*) filter (where status = 'waiting' and created_at < now() - interval '15 minutes') as waiting")
            ->groupBy('connection_id')->get()->keyBy('connection_id');
        $connections = Connection::query()->orderBy('id')->get();
        $names = $directory->names(array_values($connections->map(fn (Connection $one): int => $one->agency_id)->unique()->all()));
        $lines = [];

        foreach ($connections as $one) {
            $alert = $this->problem($one, (int) ($busy->get($one->id)->failed ?? 0), (int) ($busy->get($one->id)->waiting ?? 0));

            if ($alert !== $one->alert) {
                $lines[] = ($names[$one->agency_id] ?? 'An agency').", {$one->crm->label()}: ".($alert === null ? 'working again.' : self::WORDS[$alert].'.');
                $one->update(['alert' => $alert, 'alert_at' => $alert === null ? null : now()]);
            }
        }

        $lines = [...$lines, ...$this->silent($connections)];
        $email = $settings->get('feeds.alert-email');

        if ($lines !== [] && is_string($email) && $messenger->canEmail()) {
            $more = count($lines) > 20 ? ['And '.(count($lines) - 20).' more.'] : [];
            $messenger->email($email, new Letter('CRM feeds need a look', 'CRM feeds have changed', 'team', [...array_slice($lines, 0, 20), ...$more], button: 'Open CRM feeds', link: url('/admin/feeds'), key: 'feeds.watch'));
        }

        $this->tellWaiting($messenger, $features);

        return self::SUCCESS;
    }

    private function problem(Connection $one, int $failed, int $waiting): ?string
    {
        // Three times the usual longest wait, but never under 2 days or over 10.
        $limit = $one->usual_hours === null ? 96 : max(48, min(240, $one->usual_hours * 3));

        return match (true) {
            ! $one->is_on => null,
            $failed >= 3, $one->collect_fails >= 3 => 'failing',
            $waiting > 0 => 'stuck',
            $one->last_received_at !== null => $one->last_received_at->lt(now()->subHours($limit)) ? 'quiet' : null,
            // Waiting for the CRM company is not the agency's fault.
            $one->asked_at !== null && $one->ready_at === null => null,
            default => ($one->ready_at ?? $one->created_at)->lt(now()->subDays(3)) ? 'never' : null,
        };
    }

    /**
     * When every agency on one CRM goes quiet in work hours, the CRM itself has stopped.
     *
     * @param  Collection<int, Connection>  $connections
     * @return list<string>
     */
    private function silent(Collection $connections): array
    {
        $now = now('Australia/Melbourne');

        if ($now->isWeekend() || $now->hour < 13 || $now->hour > 18) {
            return [];
        }

        $lines = [];

        foreach ($connections->filter(fn (Connection $one): bool => $one->is_on && $one->last_received_at !== null && $one->last_received_at->gt(now()->subDays(4)))->groupBy(fn (Connection $one): string => $one->crm->value) as $key => $group) {
            $last = $group->max('last_received_at');

            // Told once a day at most.
            if ($group->count() >= 5 && $last->lt(now()->subHours(4)) && Cache::add("feeds.silent.{$key}", true, now()->addDay())) {
                $lines[] = Crm::from((string) $key)->label().": nothing from any of its {$group->count()} agencies for 4 hours. The CRM itself may have stopped.";
            }
        }

        return $lines;
    }

    /** Tells agencies when the CRM they waited for is open. */
    private function tellWaiting(Messenger $messenger, Features $features): void
    {
        if (! $messenger->canEmail()) {
            return;
        }

        foreach (Wish::query()->with('user')->whereNull('told_at')->limit(200)->get() as $wish) {
            if ($features->enabled('feeds.self-service', $wish->user) && $features->enabled($wish->crm->switch(), $wish->user)) {
                $wish->update(['told_at' => now()]);
                // It sent files by hand until now. Now we can ask for the real link.
                $wish->crm->weAsk() && Connection::query()->where(['agency_id' => $wish->agency_id, 'crm' => $wish->crm->value])->whereNull('asked_at')->update(['asked_at' => now()]);
                $messenger->email($wish->user->email, new Letter("You can connect {$wish->crm->label()} now", "{$wish->crm->label()} is ready", $wish->user->firstName(), ['You asked us to tell you. It takes a few minutes, and your listings then come by themselves.'], button: 'Connect now', link: url('/crm'), key: 'feeds.crm-ready'));
            }
        }
    }
}
