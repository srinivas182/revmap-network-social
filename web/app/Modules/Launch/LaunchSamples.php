<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** Opens everything that works without another company, so testers see the site and not a closed door. */
final class LaunchSamples implements AddsSamples, ProvidesSamples
{
    public function __construct(private readonly Waves $waves, private readonly Features $features) {}

    public function order(): int
    {
        return 5;
    }

    /** A switch that came with a later version opens here by itself. One that somebody touched stays as they left it. */
    public function add(): void
    {
        foreach (['first', 'more', 'law'] as $wave) {
            foreach (Waves::ALL[$wave]['keys'] as $key) {
                if ($key !== 'payouts.send' && ! $this->features->isTouched($key)) {
                    $this->features->change($key, Audience::Everyone, 'New on the test server');
                }
            }
        }
    }

    public function samples(Cast $cast): void
    {
        // The words of selling, offers and rewards were agreed for testing. Sending money to a bank stays off: it needs the accountant.
        foreach (['first', 'more', 'law'] as $wave) {
            $this->waves->open($wave, Audience::Everyone, 'Test server');
        }

        $this->features->change('payouts.send', Audience::Off, 'Test server');

        foreach (['listings.reports', 'listings.photo-rooms', 'records.photo-rooms', 'module.watchover', 'access.app'] as $switch) {
            $this->features->change($switch, Audience::Everyone, 'Test server');
        }
    }
}
