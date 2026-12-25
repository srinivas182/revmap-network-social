<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Rentals\Contracts\Renting;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;

/** Applying is open only with the name of a lawyer, in the states that HQ chose, and for a home of an agent. */
final readonly class Gate implements Renting
{
    public function __construct(private Features $features, private Settings $settings, private PublicHomes $homes) {}

    public function isOpen(?User $user = null): bool
    {
        return $this->features->enabled('module.rentals', $user) && filled($this->settings->get('rentals.advice'));
    }

    public function takes(int $listingId, ?User $user): bool
    {
        $home = $this->isOpen($user) ? $this->homes->find($listingId) : null;

        return $home !== null && $home->market === 'rent' && $home->kind !== 'holiday' && $home->agentId !== null && $home->ownerId === null && in_array($home->status, ['active', 'coming_soon', 'under_offer'], true) && in_array($home->state, array_map(trim(...), explode(',', (string) $this->settings->get('rentals.states'))), true);
    }
}
