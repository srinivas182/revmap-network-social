<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Inbox\Contracts\Conversations;
use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** An owner who sold alone gives the home to an agent. What people asked before goes along, with everything that was said. */
final readonly class OnListingChanged
{
    public function __construct(private Conversations $talks, private Alerts $alerts) {}

    public function handle(RecordedEvent $event): void
    {
        $home = (int) $event->payload['listing_id'];
        $asked = Lead::query()->where(['list' => 'ask', 'kind' => 'home', 'subject_id' => $home])->whereNull('ended_at')->whereNull('cleared_at');

        if (! (clone $asked)->where('board', 'like', 'u:%')->exists() || ($target = Target::find('home', $home)) === null || $target->agent === null) {
            return;
        }

        foreach ($asked->where('board', '<>', $target->board)->lazyById(100) as $lead) {
            DB::transaction(function () use ($lead, $target): void {
                $lead->update(['board' => $target->board, 'agent_id' => $target->agent, 'stage_id' => Board::stages($target->board)->firstOrFail()->id, 'late_told_at' => null, 'moved_at' => now()]);
                $lead->note('given', "{$target->to}, who sells the home now", null);
                $this->talks->hand($lead->id, (int) $target->agent);
            });
            $this->alerts->came($lead->refresh(), $target, false);
        }
    }
}
