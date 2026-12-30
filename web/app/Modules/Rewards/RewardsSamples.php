<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Settings\Settings;

/** Three made-up rules that are live, and money in the wallet of the Socialiser. HQ changes the numbers. */
final class RewardsSamples implements AddsSamples, ProvidesSamples
{
    public function __construct(private readonly Settings $settings, private readonly Ledger $ledger) {}

    public function order(): int
    {
        return 45;
    }

    /** The name says who earns when the seller pays (Wes, 30 December 2026). The numbers stay. */
    public function add(): void
    {
        RewardRule::query()->where('name', 'Listing fee: who introduced the agent')->update(['name' => 'Seller side listing bonus: who referred the payer']);
    }

    public function samples(Cast $cast): void
    {
        $this->settings->set('rewards.advice', Cast::APPROVED, 'Test server');

        foreach ([
            ['Seller side listing bonus: who referred the payer', 'listing', 'fee', ['shares' => ['sre' => 8000, 'introducer' => 2000], 'release' => 'ended', 'days' => 14, 'check' => 'none']],
            ['Social fee: people who shared the home', 'listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 14, 'check' => 'over', 'over' => 20_000, 'both' => 'first']],
            ['Local adverts: who introduced the business', 'advert', 'whole', ['shares' => ['sre' => 8000, 'introducer' => 2000], 'months' => 12, 'release' => 'paid', 'days' => 14, 'check' => 'none']],
        ] as [$name, $kind, $part, $terms]) {
            $rule = RewardRule::query()->create(['name' => $name, 'kind' => $kind, 'part' => $part, 'status' => 'live', 'live_at' => now()->subDays(80), 'tried_at' => now()->subDays(81), 'terms' => Terms::from($terms)->toArray()]);
            $rule->update(['series' => $rule->id]);
        }

        $jack = $cast->person('socialiser');

        foreach ([['a home in Lara was sold', 34_150], ['a home in Torquay was sold', 41_200], ['a business you introduced paid', 1_800]] as $at => [$words, $cents]) {
            $this->ledger->stand("correction:sample-share-{$at}", [new Balance(Account::Ready, $cents, $jack->id, "Shared, and {$words}"), new Balance(Account::Sre, -$cents)], 'correction', "Shared, and {$words}");
        }
    }
}
