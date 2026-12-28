<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Modules\Listings\Contracts\HomesToPublish;
use App\Platform\Events\RecordedEvent;

/** A home that came from a referral is sold: the referral is done. When the sale falls through, it is open again. */
final readonly class OnListingChanged
{
    public function __construct(private Desk $desk, private Bonuses $bonuses, private HomesToPublish $homes) {}

    public function handle(RecordedEvent $event): void
    {
        foreach (Referral::query()->where('listing_id', (int) $event->payload['listing_id'])->whereIn('step', ['listed', 'won'])->get() as $one) {
            $status = (string) $event->payload['status'];

            if ($one->step === 'listed' && $status === 'sold') {
                $this->desk->end($one, true, 'The home is sold', null);
                $this->bonuses->sold($one, (int) $this->homes->soldFor((int) $one->listing_id));
            } elseif ($one->step === 'won' && $status === 'sold') {
                // The price was written later.
                $this->bonuses->sold($one, (int) $this->homes->soldFor((int) $one->listing_id));
            } elseif ($one->step === 'won' && in_array($status, ['active', 'under_offer'], true)) {
                $one->go('listed', null, 'The home is for sale again', ['ended_why' => null]);
                $this->bonuses->fellThrough($one);
            }
        }
    }
}
