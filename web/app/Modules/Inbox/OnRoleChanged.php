<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** Someone who left an agency no longer reads its conversations. Who takes over does. */
final class OnRoleChanged
{
    public function __construct(private readonly AgencyDirectory $directory) {}

    public function handle(RecordedEvent $event): void
    {
        ['user_id' => $person, 'agency_id' => $agency, 'status' => $status] = $event->payload;

        if ($status !== 'ended' || $agency === null || isset($this->directory->everyone($agency)[$person])) {
            return;
        }

        $heir = isset($this->directory->team($agency)[$event->payload['heir_id'] ?? 0]) ? $event->payload['heir_id'] : $this->directory->owner($agency);

        foreach (Thread::query()->where('agency_id', $agency)->whereExists(fn ($query) => $query->from('thread_people')->whereColumn('thread_id', 'threads.id')->where(['user_id' => $person, 'side' => 'agent']))->lazyById(200) as $thread) {
            DB::table('thread_people')->where(['thread_id' => $thread->id, 'user_id' => $person, 'side' => 'agent'])->delete();
            $heir === null || $thread->join((int) $heir, Side::Agent);
        }
    }
}
