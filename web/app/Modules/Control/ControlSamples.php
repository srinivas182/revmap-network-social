<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** On a test server the search of HQ is on, so the team can try it. */
final readonly class ControlSamples implements ProvidesSamples
{
    public function __construct(private Features $features) {}

    public function order(): int
    {
        return 1;
    }

    public function samples(Cast $cast): void
    {
        $this->features->isTouched('control.find') || $this->features->change('control.find', Audience::Everyone, 'Test site, sprint 109');
    }
}
