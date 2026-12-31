<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Inspections\Contracts\Viewing;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;

final class Offers implements Viewing
{
    public function __construct(private readonly Features $features, private readonly OpenTimes $times, private readonly Visits $visits, private readonly Settings $settings, private readonly EarlyHomes $early) {}

    public function offers(?User $user, int $homeId): array
    {
        $home = $this->features->enabled('inspections.on', $user) ? $this->times->home($homeId) : null;

        // Coming soon: the days are for people with Early Access until the home is open to everyone (Wes, 31 December 2026).
        if ($home !== null && $home->isSoon && ! $this->sees($user, $home)) {
            return ['open' => false, 'private' => false, 'hidden' => true, 'soon' => true];
        }

        return ['soon' => false, 'open' => $home !== null && $home->isOpen, 'private' => $home !== null && $this->visits->slots($home) !== [], 'hidden' => $home !== null && (bool) $this->settings->get('inspections.sign-in')];
    }

    public function sees(?User $user, VisitHome $home): bool
    {
        return ! $home->isSoon || $this->early->hasKey($user) || ($user !== null && in_array($user->id, [$home->agentId, ...$home->withAgents], true));
    }

    public function busy(int $agentId): array
    {
        return $this->visits->busy($agentId);
    }
}
