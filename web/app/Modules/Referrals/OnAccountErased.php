<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Events\RecordedEvent;

/** The person who was referred may still be helped. Who sent them goes. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];
        Referral::query()->where('user_id', $id)->whereIn('step', array_keys(Referral::UNSENT))->delete();
        Referral::query()->where('user_id', $id)->toBase()->update(['user_id' => null]);
        // An offer that nobody can answer any more goes back to SRE.
        Referral::query()->where(['agent_id' => $id, 'step' => 'offered'])->get()->each(fn (Referral $one) => $one->go('new', null, 'The agent left', ['agent_id' => null, 'agency_id' => null, 'offered_at' => null]));
    }
}
