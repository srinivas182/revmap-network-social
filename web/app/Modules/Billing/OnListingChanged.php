<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Listings\Contracts\HomesToPublish;
use App\Platform\Events\RecordedEvent;

final class OnListingChanged
{
    public function __construct(private readonly Fees $fees, private readonly HomesToPublish $homes) {}

    public function handle(RecordedEvent $event): void
    {
        ['listing_id' => $id, 'status' => $status, 'fields' => $fields] = $event->payload;

        if (array_intersect($fields, ['price', 'rent_week']) !== [] && ($value = $this->homes->value((int) $id)) !== null) {
            $this->fees->priced((int) $id, $value);
        }

        if (in_array('status', $fields, true) && in_array($status, ['sold', 'withdrawn', 'off_market'], true)) {
            $this->fees->end((int) $id, $status === 'sold');
        } elseif (in_array('status', $fields, true) && in_array($status, ['early_access', 'coming_soon', 'active', 'under_offer'], true)) {
            $this->fees->resume((int) $id);
        }
    }
}
