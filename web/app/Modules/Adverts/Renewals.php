<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Till;
use App\Platform\Settings\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** An advert that goes on by itself: a week before, the person reads the price. Three days before, the card is asked. */
final readonly class Renewals
{
    /** Days before the end. */
    private const TELL = 7;

    private const TAKE = 3;

    public function __construct(private Till $till, private Desk $desk, private Settings $settings) {}

    public function run(): void
    {
        $this->tell();
        $this->take();
    }

    /** The place is held from the day we tell them, so nobody takes it in the last week. */
    private function tell(): void
    {
        $due = Advert::query()->where(['status' => 'live', 'renews' => true])->whereNotNull('user_id')->whereBetween('ends_on', [today()->addDays(self::TAKE + 2)->toDateString(), today()->addDays(self::TELL)->toDateString()])->whereNotIn('id', Advert::query()->whereNotNull('renews_of')->select('renews_of'))->orderBy('id')->get();
        $shelf = collect($this->till->shelf('advert'));

        foreach ($due->groupBy(fn (Advert $one): string => ($one->campaign ?? "one-{$one->id}").$one->ends_on->toDateString()) as $group) {
            $next = $group->filter(fn (Advert $one): bool => ! $this->hasNext($one))->map(fn (Advert $one): ?Advert => $this->hold($one, $shelf->firstWhere('rule.spot', $one->spot->value)))->filter()->values();
            $first = $group->firstOrFail();

            if ($next->isEmpty()) {
                $group->contains($this->hasNext(...)) || $this->desk->tell($first, "Your advert ends on {$first->ends_on->format('j F')}", "It cannot go on by itself: the place in {$first->postcode} is taken after that day, or not on sale. You can choose another place.", 'Choose a place', "/my-adverts/new?again={$first->id}");

                continue;
            }

            $off = self::off($next->unique('postcode')->count(), $this->settings);
            $next->each(fn (Advert $one) => $one->update(['renew_price' => intdiv((int) $one->renew_price * (100 - $off) + 50, 100)]));
            $total = '$'.number_format($next->sum('renew_price') / 100, 2);
            $day = $first->ends_on->subDays(self::TAKE)->format('j F');
            $this->desk->tell($first, "Your advert goes on after {$first->ends_on->format('j F')}", "On {$day} we take {$total} from your card for {$first->months} more ".($first->months === 1 ? 'month' : 'months').' in '.$this->places($next).'. Do you not want this? Turn it off before that day, and nothing is taken.', 'See or turn it off');
        }
    }

    private function take(): void
    {
        $due = Advert::query()->where('status', 'unpaid')->whereNotNull('renews_of')->whereNull('renew_tried_at')->where('starts_on', '<=', today()->addDays(self::TAKE + 1)->toDateString())->orderBy('id')->get();

        foreach ($due->groupBy(fn (Advert $one): string => ($one->campaign ?? "one-{$one->id}").$one->starts_on->toDateString()) as $group) {
            $old = Advert::query()->whereKey($group->pluck('renews_of'))->get()->keyBy('id');
            // They changed their mind, bought it by hand, or the advert was stopped meanwhile.
            [$go, $stop] = $group->partition(fn (Advert $one): bool => $one->starts_on->gt(today()) && ($before = $old->get($one->renews_of)) !== null && $before->renews && $before->status === 'live' && ! $this->hasNext($before));
            $stop->each(fn (Advert $one) => $one->delete());

            if ($go->isEmpty()) {
                continue;
            }

            $go->each(fn (Advert $one) => $one->update(['renew_tried_at' => now(), 'held_until' => $one->starts_on]));
            $shelf = collect($this->till->shelf('advert'));
            $off = self::off($go->unique('postcode')->count(), $this->settings);
            $first = $go->firstOrFail();
            $orders = array_values($go->map(fn (Advert $one): Order => new Order((int) ($shelf->firstWhere('rule.spot', $one->spot->value)['id'] ?? 0), $one->id, self::words($one), postcode: $one->postcode, times: $one->months, off: $off))->all());

            if (! $this->till->again('advert', (int) $first->renews_of, $orders, (int) $go->sum('renew_price'))) {
                $this->failed($go);
            }
        }
    }

    /**
     * The card said no, or the price went up. Nothing was taken.
     *
     * @param  Collection<int, Advert>  $adverts
     */
    public function failed(Collection $adverts): void
    {
        $first = $adverts->first();
        $old = $first === null ? null : Advert::query()->whereKey($first->renews_of)->first();
        $adverts->each(fn (Advert $one) => $one->delete());
        $old !== null && $this->desk->tell($old, 'Your advert could not go on by itself', "We took nothing from your card. It ends on {$old->ends_on->format('j F')}. Keep your place with one press.", 'Keep my place', "/my-adverts/new?again={$old->id}");
    }

    public static function words(Advert $one): string
    {
        return "{$one->postcode}, {$one->starts_on->format('j M Y')} to {$one->ends_on->format('j M Y')}, {$one->business}";
    }

    public static function off(int $count, Settings $settings): int
    {
        return $count >= (int) $settings->get('adverts.bundle-from') ? (int) $settings->get('adverts.bundle-percent') : 0;
    }

    /** @param array<string, mixed>|null $offer */
    private function hold(Advert $one, ?array $offer): ?Advert
    {
        $price = $offer === null ? null : $this->till->price((int) $offer['id'], postcode: $one->postcode);

        if ($offer === null || $price === null) {
            return null;
        }

        return DB::transaction(function () use ($one, $offer, $price): ?Advert {
            Room::lock($one->postcode, $one->spot);
            $from = $one->ends_on->addDay();
            $to = $from->addDays((int) $offer['rule']['days'] * $one->months - 1);

            // An offer with an end date is not carried on: nobody has checked a new date.
            return Room::isFull($one->postcode, $one->spot, $from, $to) ? null : Advert::query()->create([...$one->only(['user_id', 'postcode', 'category', 'business', 'title', 'words', 'website', 'phone', 'licence', 'picture', 'quote_only', 'months', 'campaign']), 'spot' => $one->spot, 'status' => 'unpaid', 'starts_on' => $from, 'ends_on' => $to, 'held_until' => $from, 'renews' => true, 'renews_of' => $one->id, 'renew_price' => $price * $one->months]);
        });
    }

    private function hasNext(Advert $one): bool
    {
        return Advert::query()->where(['user_id' => $one->user_id, 'postcode' => $one->postcode, 'spot' => $one->spot->value])->whereIn('status', ['live', 'waiting'])->where('starts_on', '>', $one->ends_on->toDateString())->exists();
    }

    /** @param Collection<int, Advert> $adverts */
    private function places(Collection $adverts): string
    {
        $codes = $adverts->pluck('postcode')->unique()->values();

        return $codes->count() > 4 ? "{$codes->count()} postcodes" : $codes->join(', ', ' and ');
    }
}
