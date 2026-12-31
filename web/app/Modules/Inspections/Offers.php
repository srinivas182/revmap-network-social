<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Inspections\Contracts\Viewing;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;

final class Offers implements Viewing
{
    public function __construct(private readonly Features $features, private readonly OpenTimes $times, private readonly Visits $visits, private readonly Settings $settings) {}

    public function offers(?User $user, int $homeId): array
    {
        $home = $this->features->enabled('inspections.on', $user) ? $this->times->home($homeId) : null;

        return ['open' => $home !== null && $home->isOpen, 'private' => $home !== null && $this->visits->slots($home) !== [], 'hidden' => $home !== null && (bool) $this->settings->get('inspections.sign-in')];
    }

    public function busy(int $agentId): array
    {
        return $this->visits->busy($agentId);
    }
}
