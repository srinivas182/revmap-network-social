<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Platform\Settings\Settings;
use Illuminate\Support\Arr;

/** The rules of one home in plain words. Every buyer, the agent and the seller read the same lines. */
final class Rules
{
    /** @return list<string> */
    public static function of(Round $round, string $zone): array
    {
        $options = Options::of($round);
        $words = array_map(fn (string $one): string => match ($one) {
            'count' => 'how many buyers there are', 'rank' => 'their own place', 'best' => 'the highest price', 'values' => 'all prices', 'firm' => 'how many offers have no conditions', default => 'the countdown'
        }, array_values(array_diff($options->buyers, ['clock'])));
        $end = $round->ends_at->setTimezone($zone)->format('l j F Y, g:i a');

        return array_values(array_filter([
            match ($round->method) {
                'tender' => 'This home is sold by tender. Offers are sealed: the agent and the seller look at them after it closes.', 'interest' => 'The seller asks for expressions of interest, and then decides how to go on.', default => null
            },
            match ($round->type) {
                'interest' => 'A price and a few words are enough. The seller hears that you are interested.', 'serious' => 'This is for buyers who are ready: with ID, the name of your conveyancer, and all your terms.', default => null
            },
            $round->starts_at === null ? null : 'Offers open on '.$round->starts_at->setTimezone($zone)->format('l j F Y, g:i a').'.',
            $options->takes ? null : 'Buyers register and hear the news. The agent takes offers later.',
            $round->pausedFor() !== null ? 'The countdown is paused now. It goes on with the same time that is left, and you hear it.' : ($options->isEndless ? 'There is no countdown. The seller chooses when a good offer is there.' : ($options->starts === null ? "Offers close on {$end}, by the clock where the home is." : "The countdown starts after {$options->starts['offers']} ".(($options->starts['who'] ?? 'offers') === 'buyers' ? ($options->starts['offers'] === 1 ? 'registered buyer' : 'registered buyers') : ($options->starts['offers'] === 1 ? 'offer' : 'offers')).", and then runs {$options->starts['days']} ".($options->starts['days'] === 1 ? 'day' : 'days').'. Everyone hears it at the same moment.')),
            $options->takesLate && ! $options->isEndless ? 'When the countdown is over you can still offer, until the seller has chosen.' : null,
            $options->isFirm ? 'Only offers with no conditions. So ask your bank and look at the building first.' : null,
            $options->isEndless && $round->pausedFor() === null ? null : ($round->late_minutes > 0 ? "An offer in the last {$round->late_minutes} minutes gives everyone {$round->late_minutes} more minutes, for {$round->late_hours} ".($round->late_hours === 1 ? 'hour' : 'hours').' at most.' : ($options->takesLate || $options->isEndless ? null : 'It closes on time. An offer that comes later is not taken.')),
            $options->isEndless ? null : ($round->may_end_early ? 'The seller may say yes before that day. So give a good offer early.' : 'The seller says yes to nobody before that day.'),
            $words === [] ? 'Nobody sees if there are other offers.' : 'Every buyer sees '.Arr::join($words, ', ', ' and ').'. Nobody sees names.',
            $round->needs_id ? 'You show who you are with your offer. Only the agent and the seller can open it, and it is deleted later.' : null,
            $round->may_lower ? 'You can change your offer at any time until it closes, also the price.' : 'You can make your offer better at any time until it closes. You cannot make the price lower.',
            $round->may_return ? 'You can take your offer back at any time, and offer again until it closes.' : 'You can take your offer back at any time. After that you cannot offer again for this home in this round.',
            'The seller may choose any offer, also one that is not the highest, or none.',
            'An offer here is not a contract. Nobody has to buy or sell until both have signed a contract. Ask a lawyer or conveyancer first.',
        ]));
    }

    public static function late(): int
    {
        return (int) app(Settings::class)->get('offers.late-minutes');
    }

    public static function agreement(string $host): string
    {
        return "I mean this offer. {$host} and the seller see my name, email, phone and offer. I read the rules, and I know that this is not a contract.";
    }
}
