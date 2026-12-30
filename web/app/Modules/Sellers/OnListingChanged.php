<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Events\RecordedEvent;

/** The home has its package now, so "choose a package" is old news for its sellers. */
final class OnListingChanged
{
    public function __construct(private readonly OwnerHomes $homes, private readonly Notifier $notifier) {}

    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['listing_id'];

        if (array_intersect($event->payload['fields'], ['package', 'pay_by', 'status']) === [] || ($this->homes->of([$id])[$id]->needsPackage ?? true)) {
            return;
        }

        foreach (Seller::query()->where('listing_id', $id)->whereNotNull('user_id')->pluck('user_id') as $user) {
            $this->notifier->seen((int) $user, "seller-pay.{$id}.");
        }
    }
}
