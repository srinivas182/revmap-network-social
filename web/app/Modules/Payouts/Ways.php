<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use Illuminate\Contracts\Container\Container;

/** The ways to pay that SRE has. */
final readonly class Ways
{
    private const ALL = ['bank' => BankWay::class, 'stripe' => StripeWay::class];

    public function __construct(private Container $container) {}

    public function get(string $key): Way
    {
        return $this->container->make(self::ALL[$key]);
    }

    public function isOn(string $key): bool
    {
        return $this->get($key)->missing() === null;
    }

    /** @return list<array{key: string, label: string, missing: string|null}> */
    public function all(): array
    {
        return array_map(function (string $key): array {
            $way = $this->get($key);

            return ['key' => $key, 'label' => $way->label(), 'missing' => $way->missing()];
        }, array_keys(self::ALL));
    }

    /** How this member is paid now. Stripe only when the member is ready there, and else the bank account they gave us. */
    public function of(Profile $profile): string
    {
        return $profile->way === 'stripe' && $profile->stripe_at !== null && $this->isOn('stripe') ? 'stripe' : 'bank';
    }
}
