<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** The free map needs no key, so a test server has it from the start. */
final class MapSamples implements AddsSamples, ProvidesSamples
{
    public function order(): int
    {
        return 5;
    }

    public function samples(Cast $cast): void {}

    public function add(): void
    {
        if (Integration::query()->whereIn('service', ['openstreetmap', 'google-maps', 'maptiler', 'other-map'])->doesntExist()) {
            (new Integration(['service' => 'openstreetmap', 'credentials' => []]))->fill(['is_on' => true, 'test_ok' => true, 'test_message' => 'Switched on for the test site.', 'tested_at' => now()])->save();
        }
    }
}
