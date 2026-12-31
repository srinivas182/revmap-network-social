<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Listings\Contracts\HomesToPublish;
use App\Platform\Events\RecordedEvent;

final class OnListingChanged
{
    public function __construct(private readonly Fees $fees, private readonly HomesToPublish $homes, private readonly Again $again) {}

    public function handle(RecordedEvent $event): void
    {
        ['listing_id' => $id, 'status' => $status, 'fields' => $fields] = $event->payload;

        if (array_intersect($fields, ['price', 'rent_week']) !== [] && ($value = $this->homes->value((int) $id)) !== null) {
            $this->fees->priced((int) $id, $value);
        }

        $isDone = in_array($status, ['sold', 'let'], true);

        if (in_array('status', $fields, true) && in_array($status, ['sold', 'let', 'withdrawn', 'off_market'], true)) {
            $this->fees->end((int) $id, $isDone, ['sold' => 'the rest, the home is sold', 'let' => 'the rest, the home is let'][$status] ?? 'the rest, the home is off the market');
            $isDone || $this->again->left((int) $id);
        } elseif (in_array('status', $fields, true) && in_array($status, ['early_access', 'coming_soon', 'active', 'under_offer'], true)) {
            $this->fees->resume((int) $id);
            $this->again->back((int) $id);
        }

        // What is due today gets its invoice now, so nobody looks for it in vain.
        foreach (FeePlan::query()->where('listing_id', (int) $id)->whereHas('parts', fn ($part) => $part->where('status', 'waiting')->where('due_on', '<=', Product::today()))->distinct()->pluck('payer_id') as $payer) {
            WriteInvoice::dispatch((int) $payer)->afterCommit();
        }
    }
}
