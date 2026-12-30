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

        // A new version beside the old one, so what was earned with the old one stays. Only once: what HQ changes after this stays.
        foreach (RewardRule::query()->where(['kind' => 'listing', 'status' => 'live'])->whereIn('part', ['fee', 'social'])->get() as $old) {
            $series = RewardRule::query()->where('series', $old->series)->get();

            if ($series->contains(fn (RewardRule $one): bool => ($one->terms['release'] ?? null) === 'closed')) {
                continue;
            }

            $old->update(['status' => 'ended', 'ended_at' => now()]);
            RewardRule::query()->create(['series' => $old->series, 'version' => 1 + (int) $series->max('version'), 'name' => $old->part === 'social' ? 'Socialiser Network Bonus: the best five who shared' : $old->name, 'kind' => 'listing', 'part' => $old->part, 'status' => 'live', 'live_at' => now(), 'tried_at' => now(), 'terms' => self::quick($old->part)]);
        }

        $this->answers();
    }

    /** What Hitesh found in the old admin (30 December 2026). A rule that HQ changed itself stays. */
    private function answers(): void
    {
        foreach (RewardRule::query()->where(['kind' => 'listing', 'status' => 'live'])->whereIn('part', ['fee', 'social'])->get() as $old) {
            $terms = $old->read();
            $isOld = $old->part === 'fee' ? array_diff_assoc(Split::OLD_LEVELS, $terms->shares) === [] : $terms->credit === 'top' && ! array_key_exists('raise', $old->terms);

            if (! $isOld) {
                continue;
            }

            $new = $old->part === 'fee' ? ['shares' => Split::terms()['fee']['shares']] : ['raise' => Split::terms()['social']['raise']];
            $old->update(['status' => 'ended', 'ended_at' => now()]);
            RewardRule::query()->create(['series' => $old->series, 'version' => 1 + (int) RewardRule::query()->where('series', $old->series)->max('version'), 'name' => $old->name, 'kind' => 'listing', 'part' => $old->part, 'status' => 'live', 'live_at' => now(), 'tried_at' => now(), 'terms' => Terms::from([...$old->terms, ...$new])->toArray()]);
        }
    }

    /**
     * Testers see the result at once. On the live site it waits 14 days, so money can still go back.
     *
     * @return array<string, mixed>
     */
    private static function quick(string $part): array
    {
        return Terms::from([...(Split::terms()[$part] ?? []), 'days' => 0])->toArray();
    }

    public function samples(Cast $cast): void
    {
        $this->settings->set('rewards.advice', Cast::APPROVED, 'Test server');

        foreach ([
            ['Seller side listing bonus: who referred the payer', 'listing', 'fee', self::quick('fee')],
            ['Socialiser Network Bonus: the best five who shared', 'listing', 'social', self::quick('social')],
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
