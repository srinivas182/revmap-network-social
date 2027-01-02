<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** One home that takes offers now, with three buyers. */
final class OffersSamples implements AddsSamples, ProvidesSamples
{
    public function __construct(private readonly Deal $deal, private readonly OpenTimes $homes, private readonly Settings $settings, private readonly Plans $plans) {}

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

        $this->round($visit, $cast->person('agent'), $home['price'] ?? 800_000, $cast->person(...));
    }

    /** @param callable(string): User $person */
    private function round(VisitHome $visit, User $agent, int $price, callable $person, int $days = 5): void
    {
        $this->plans->now($visit->id) !== null || $this->plans->start($visit->id, null, 'Offers for 30 days', 30, 0, null);
        $round = $this->deal->open($visit, $agent, [
            'ends' => CarbonImmutable::now('Australia/Melbourne')->addDays($days)->setTime(17, 0)->utc(), 'late' => true, 'early' => true, 'shows' => 'best', 'id' => false,
            'terms' => ['deposit' => 10, 'days' => 60, 'conditions' => ['finance', 'building'], 'note' => 'We hope to stay until the end of the school term.'],
            'options' => ['buyers' => ['count', 'rank', 'best', 'firm', 'clock'], 'public' => ['count', 'clock'], 'label' => 'Best and final offers', 'near' => true],
        ]);

        foreach ([['buyer', 0.96, ['finance', 'building'], 'We love the garden.'], ['buyer2', 0.98, ['finance'], 'Our children go to the school in this street.'], ['renter', 1.01, [], 'Cash, no bank needed.']] as [$who, $part, $conditions, $words]) {
            $user = $person($who);
            [$first, $last] = [Str::before($user->name, ' '), Str::after($user->name, ' ')];
            $needs = in_array('finance', $conditions, true);
            $more = ['buyers' => [['for' => 'me', 'first' => $first, 'last' => $last, 'email' => $user->email, 'phone' => $user->phone ?? '0412 000 111', 'address' => null, 'company' => null, 'abn' => null]], 'loan' => $needs ? ['needs' => true, 'spoke' => true, 'sum' => (int) round($price * 0.7 / 1000) * 1000, 'lender' => 'Bay Bank', 'days' => 21] : ['needs' => false], 'deposit' => ['sum' => null, 'exchange' => null, 'days' => null], 'settle' => ['day' => null, 'possession' => null, 'flexible' => ! $needs], 'texts' => ['goods' => 'Dishwasher and curtains', 'special' => null, 'comments' => null]];
            $this->deal->offer($round->id, $user, ['price' => (int) round($price * $part / 1000) * 100_000, 'deposit' => 10, 'days' => 60, 'conditions' => $conditions, 'words' => $words], 'I mean this offer.', details: $more);
        }
    }

    /** Every sample person has a mobile, because a buyer is chosen with a code. These numbers are kept for films, so they belong to nobody. */
    public function add(): void
    {
        foreach (User::query()->where('email', 'like', '%'.Cast::DOMAIN)->whereNull('phone')->get() as $one) {
            $one->forceFill(['phone' => ['0491 570 006', '0491 570 156', '0491 570 157', '0491 570 158', '0491 570 159'][$one->id % 5]])->save();
        }

        $this->keepOne();
    }

    /** The time of the first one is over after some days. Then another sample home takes offers, so a tester always finds one to change. */
    private function keepOne(): void
    {
        $person = fn (string $who): User => User::query()->where('email', $who.Cast::DOMAIN)->firstOrFail();
        $agent = User::query()->where('email', 'agent'.Cast::DOMAIN)->first();
        $buyer = User::query()->where('email', 'buyer'.Cast::DOMAIN)->first();

        if ($agent === null || $buyer === null || Round::query()->where('status', 'open')->where('ends_at', '>', now()->addDays(2))->whereHas('offers', fn ($offer) => $offer->where('user_id', $buyer->id)->where('status', 'in'))->exists()) {
            return;
        }

        $mine = Round::query()->where('opened_by', $agent->id)->orderBy('id')->pluck('listing_id')->unique();

        foreach ($mine as $id) {
            $visit = $this->homes->home((int) $id);

            if ($visit !== null && $visit->isOpen && ! $visit->isRental && Round::query()->where('listing_id', $id)->whereIn('status', ['open', 'agreed'])->doesntExist()) {
                $this->round($visit, $agent, 800_000, $person, 14);

                return;
            }
        }
    }
}
