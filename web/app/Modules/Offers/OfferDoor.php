<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\OpensPages;
use App\Platform\Roles\Role;

/** The side that sells opens a round as the seller or the agent. For anyone else the page decides. */
final readonly class OfferDoor implements OpensPages
{
    public function __construct(private View $view, private CurrentRole $current) {}

    public function mayOpen(User $user, int $id): ?bool
    {
        $home = Round::query()->whereKey($id)->value('listing_id');

        return $home !== null && $this->view->isHost($user, $this->current->get(), (int) $home) && $this->current->get()?->role !== Role::Buyer ? true : null;
    }
}
