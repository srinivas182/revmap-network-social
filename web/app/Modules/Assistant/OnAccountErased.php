<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** Calls that are still to come are cancelled, and past ones lose the name. What an agent answered goes too. */
final readonly class OnAccountErased
{
    public function __construct(private Booker $booker) {}

    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];
        $theirs = fn () => Call::query()->where('person_id', $id)->whereNull('cleared_at');

        foreach ($theirs()->where('status', 'booked')->where('starts_at', '>', now())->get() as $call) {
            $this->booker->cancel($call, true, null);
        }

        foreach (Call::query()->where(['agent_id' => $id, 'status' => 'booked'])->where('starts_at', '>', now())->get() as $call) {
            $this->booker->cancel($call, false, 'This person no longer works with us. Please choose another agent.');
        }

        $theirs()->update(Call::CLEARED + ['cleared_at' => now()]);
        DB::table('assistant_replies')->where('user_id', $id)->delete();
        DB::table('assistant_hours')->where('user_id', $id)->delete();
    }
}
