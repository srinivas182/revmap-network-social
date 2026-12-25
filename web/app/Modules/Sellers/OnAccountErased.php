<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Inbox\Contracts\Conversations;
use App\Platform\Events\RecordedEvent;

/** Cards and papers go with the person. The home stays with the agent. */
final readonly class OnAccountErased
{
    public function __construct(private Papers $papers, private Conversations $talks) {}

    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];
        Proof::query()->where('user_id', $id)->whereNull('files_gone_at')->get()->each($this->papers->drop(...));
        Seller::query()->where('user_id', $id)->pluck('listing_id')->each(fn (int $home) => $this->talks->closeTo($home, $id));
        Seller::query()->where('user_id', $id)->delete();
        Ask::query()->where('user_id', $id)->delete();
        Card::query()->where('user_id', $id)->delete();
    }
}
