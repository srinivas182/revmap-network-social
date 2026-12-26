<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Platform\Features\Audience;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** Opens the first wave, so testers see the site and not a closed door. */
final class LaunchSamples implements ProvidesSamples
{
    public function __construct(private readonly Waves $waves) {}

    public function order(): int
    {
        return 5;
    }

    public function samples(Cast $cast): void
    {
        $this->waves->open('first', Audience::Everyone, 'Test server');
    }
}
