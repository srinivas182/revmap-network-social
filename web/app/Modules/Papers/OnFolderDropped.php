<?php

declare(strict_types=1);

namespace App\Modules\Papers;

use App\Models\User;
use App\Modules\Leads\Contracts\LostInterest;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** A buyer deletes the folder of a home: the agent knows that this buyer is not interested any more. */
final readonly class OnFolderDropped
{
    public function __construct(private LostInterest $leads, private OpenTimes $homes, private Notifier $notifier) {}

    public function handle(RecordedEvent $event): void
    {
        $home = $this->homes->home((int) $event->payload['listing_id']);
        $user = User::query()->find((int) $event->payload['user_id']);
        $open = DB::table('home_paper_asks')->where(['listing_id' => (int) $event->payload['listing_id'], 'user_id' => (int) $event->payload['user_id']])->whereNull('ended_at');

        // A folder that brought no papers says nothing about the home.
        if ($user === null || $home === null || $open->update(['ended_at' => now()]) === 0) {
            return;
        }

        $day = now($home->zone)->format('j F Y');
        $lead = $this->leads->gone($home->id, $user, "Property folder deleted on {$day}");
        $agent = $home->agentId === null ? null : User::query()->find($home->agentId);
        $agent === null || $this->notifier->tell($agent, new Alert(AlertKind::Lead, "papers.gone.{$home->id}.{$user->id}.{$event->id}", 'This buyer is no longer interested in this property', "{$user->name}, {$home->fullAddress}. The folder was deleted on {$day}.", $lead === null ? '/enquiries' : "/enquiries/{$lead}"));
    }
}
