<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Search\Contracts\HomeMatcher;
use App\Platform\Features\Features;
use Illuminate\Console\Command;

/** Each morning: new homes that fit a client, in one alert for the agent. */
final class ClientsClock extends Command
{
    protected $signature = 'clients:clock';

    protected $description = 'Tell buyers agents about new homes that fit their clients';

    public function handle(HomeMatcher $matcher, Notifier $notifier, Features $features): int
    {
        if (! $features->enabled('module.clients')) {
            return self::SUCCESS;
        }

        foreach (Brief::query()->whereIn('status', ['new', 'open'])->distinct()->pluck('agent_id') as $agent) {
            $user = User::query()->whereKey($agent)->first();
            $lines = [];

            foreach (Brief::query()->where('agent_id', $agent)->whereIn('status', ['new', 'open'])->orderBy('id')->limit(200)->get() as $brief) {
                $new = count($matcher->newer($brief->wish, $brief->looked_at->max(now()->subDay()->toImmutable())));
                $new > 0 && $lines[] = "{$new} for {$brief->name}";
            }

            $user !== null && $lines !== [] && $notifier->tell($user, new Alert(AlertKind::Client, 'clients.new.'.today()->toDateString(), 'New homes fit your clients', mb_substr(implode(', ', $lines).'.', 0, 200), '/clients'));
        }

        return self::SUCCESS;
    }
}
