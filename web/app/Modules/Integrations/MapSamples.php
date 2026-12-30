<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** What needs no real key: the free map, a made-up bank account of SRE, and payouts with the test keys of Stripe. */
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

        if (Integration::query()->whereKey('bank-file')->doesntExist()) {
            (new Integration(['service' => 'bank-file', 'credentials' => ['account_name' => 'SRE Test Account', 'bsb' => '999-999', 'number' => '123456789', 'bank' => 'TST', 'user_id' => '000000', 'balance' => 'No']]))->fill(['is_on' => true, 'test_ok' => true, 'test_message' => 'A made-up account for the test site. No bank takes this file.', 'tested_at' => now()])->save();
        }

        $stripe = Integration::query()->find('stripe');

        if ($stripe?->is_on && str_contains($stripe->credentials['secret_key'] ?? '', '_test_') && Integration::query()->whereKey('stripe-connect')->doesntExist()) {
            (new Integration(['service' => 'stripe-connect', 'credentials' => []]))->fill(['is_on' => true, 'test_ok' => true, 'test_message' => 'Switched on for the test site, with the test keys of Stripe.', 'tested_at' => now()])->save();
        }
    }
}
