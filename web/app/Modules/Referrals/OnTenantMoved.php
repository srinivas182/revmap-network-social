<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Events\RecordedEvent;

/** The agent says that a referred tenant moved in, or takes that back. */
final readonly class OnTenantMoved
{
    public function __construct(private Desk $desk, private Bonuses $bonuses) {}

    public function handle(RecordedEvent $event): void
    {
        $one = Referral::query()->where(['lead_id' => (int) $event->payload['lead_id'], 'kind' => Kind::Tenant->value])->first();

        if ($one === null) {
            return;
        }

        if ((bool) $event->payload['won']) {
            $one->step === 'working' && $this->desk->end($one, true, 'They have a home', null);
            $one->step === 'won' && $this->bonuses->movedIn($one);
        } elseif ($one->step === 'won') {
            $one->go('working', null, 'The agent took it back', ['ended_why' => null]);
            $this->bonuses->fellThrough($one);
        }
    }
}
