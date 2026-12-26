<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;

/** One home that takes offers now, with three buyers. */
final class OffersSamples implements ProvidesSamples
{
    public function __construct(private readonly Deal $deal, private readonly OpenTimes $homes, private readonly Settings $settings) {}

    public function order(): int
    {
        return 75;
    }

    public function samples(Cast $cast): void
    {
        $this->settings->set('offers.advice', Cast::APPROVED, 'Test server');
        State::query()->update(['may_show_best' => true]);
        // The home of the seller, so agent, seller and buyer see the same offers.
        $home = $cast->home('agent');
        $visit = $this->homes->home($home['id']);

        if ($visit === null) {
            return;
        }

        $price = $home['price'] ?? 800_000;
        $round = $this->deal->open($visit, $cast->person('agent'), [
            'ends' => CarbonImmutable::now('Australia/Melbourne')->addDays(5)->setTime(17, 0)->utc(), 'late' => true, 'early' => true, 'shows' => 'best', 'id' => false,
            'terms' => ['deposit' => 10, 'days' => 60, 'conditions' => ['finance', 'building'], 'note' => 'We hope to stay until the end of the school term.'],
        ]);

        foreach ([['buyer', 0.96, ['finance', 'building'], 'We love the garden.'], ['buyer2', 0.98, ['finance'], 'Our children go to the school in this street.'], ['renter', 1.01, [], 'Cash, no bank needed.']] as [$who, $part, $conditions, $words]) {
            $this->deal->offer($round->id, $cast->person($who), ['price' => (int) round($price * $part / 1000) * 100_000, 'deposit' => 10, 'days' => 60, 'conditions' => $conditions, 'words' => $words], 'I mean this offer.');
        }
    }
}
