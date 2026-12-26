<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** Opens everything that works without another company, so testers see the site and not a closed door. */
final class LaunchSamples implements ProvidesSamples
{
    public function __construct(private readonly Waves $waves, private readonly Features $features) {}

    public function order(): int
    {
        return 5;
    }

    public function samples(Cast $cast): void
    {
        // The words of selling, offers and rewards were agreed for testing. Sending money to a bank stays off: it needs the accountant.
        foreach (['first', 'more', 'law'] as $wave) {
            $this->waves->open($wave, Audience::Everyone, 'Test server');
        }

        $this->features->change('payouts.send', Audience::Off, 'Test server');

        foreach (['listings.reports', 'module.watchover', 'access.app'] as $switch) {
            $this->features->change($switch, Audience::Everyone, 'Test server');
        }
    }
}
