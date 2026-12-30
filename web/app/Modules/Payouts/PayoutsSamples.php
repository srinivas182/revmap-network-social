<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Settings\Settings;

/** Opens payments on a test server once, so testers can go to the last step. No real money can leave there: the bank account is made up, and Stripe has test keys. */
final readonly class PayoutsSamples implements AddsSamples, ProvidesSamples
{
    public function __construct(private Settings $settings, private Features $features) {}

    public function order(): int
    {
        return 60;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        if (filled($this->settings->real('payouts.accountant'))) {
            return;
        }

        foreach (['payouts.accountant' => 'Test site only, not a real approval', 'billing.seller-name' => 'Social Real Estate, test site', 'billing.seller-abn' => '51824753556'] as $key => $value) {
            blank($this->settings->real($key)) && $this->settings->set($key, $value, 'Test server');
        }

        $this->features->change('payouts.send', Audience::Everyone, 'Test server');
    }
}
