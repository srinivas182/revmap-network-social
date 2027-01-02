<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Best;
use App\Platform\Answers\Fact;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;
use Illuminate\Support\Str;

/** Questions about the stay on the screen. First the page and the earlier answers of the owner, then the owner. Never SRE. */
final readonly class StayAnswers implements ProvidesAnswers
{
    /** Said the same way each time, and never by AI. */
    public const ROLE = 'SRE only advertises this property. We do not own, manage, insure or guard it, and we are not the police. We cannot answer for the property or its owner. If you are in danger, call 000.';

    /** Most of the words of the question must be in the old one. Less, and it was another question. */
    private const SAME = 0.75;

    /** Words people use => the feature on the page. */
    private const FEATURES = [
        'pool' => 'Pool', 'hot tub|spa|jacuzzi' => 'Hot tub', 'wi-?fi|internet' => 'Wifi', 'pets?|dogs?|cats?' => 'Pets allowed', 'air ?con\w*|cooling' => 'Air conditioning', 'heating|heater' => 'Heating', 'fire ?place' => 'Open fireplace', 'fire ?pit' => 'Fire pit', 'bbq|barbecue|grill' => 'BBQ grill',
        'washer|washing machine|laundry' => 'Washer', 'dryer' => 'Dryer', 'dish ?washer' => 'Dishwasher', 'towels?' => 'Towels', 'linen|sheets' => 'Bed linen', 'hair ?dryer' => 'Hair dryer', 'iron' => 'Iron', 'tv|television' => 'TV', 'lift|elevator' => 'Lift', 'gym' => 'Gym', 'sauna' => 'Sauna',
        'cots?|cribs?' => 'Crib', 'high ?chairs?' => 'Highchair', 'breakfast' => 'Breakfast', 'ev|electric car|charger' => 'EV charger', 'step-?free|wheelchairs?' => 'Step-free entrance', 'bikes?|bicycles?' => 'Bikes', 'kayaks?' => 'Kayaks', 'coffee' => 'Coffee maker', 'microwave' => 'Microwave', 'oven' => 'Oven', 'bath ?tub' => 'Bathtub',
    ];

    /** Words people use => a line of Lists::NEAR, and the features that say a little of it. */
    private const NEAR = [
        'beach|sand|surf|ocean|sea' => ['Beach', ['Waterfront', 'Beach access', 'Ocean view', 'Beach view']], 'shops?|supermarket|groceries|shopping' => ['Shops', ['Walk to shops']], 'restaurants?|cafes?|pubs?|eat out' => ['Restaurants and cafes', []],
        'bus|train|tram|station|public transport' => ['Public transport', []], 'airport' => ['Airport', []], 'hospital|doctor|chemist|pharmacy' => ['Hospital or doctor', []],
    ];

    public function __construct(private Features $features) {}

    public function about(): string
    {
        return 'home';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        $stay = $asker->stay === null || ! $this->features->enabled('module.stays', $asker->user) ? null : Stay::query()->with('user')->where('status', 'live')->find($asker->stay);
        $text = Str::lower($question);

        // "What does it cost to list a stay?" is not about this one.
        if ($stay === null || preg_match('/\b(list (my|a)|advertis\w*|your (site|fee|fees)|my account|sign up|join)\b/', $text) === 1) {
            return null;
        }

        $host = $stay->user->firstName();
        $ask = [['kind' => 'owner', 'label' => "Ask {$host}, the owner"]];
        $link = "/stays/{$stay->slug}";
        $fact = new Fact($stay->name(), $this->words($stay, $host), $link);
        $replies = array_values(StayQuestion::shown($stay->id)->limit(60)->get()->map(fn (StayQuestion $one): Fact => new Fact($one->words, (string) $one->answer, $link))->all());
        $has = fn (string $pattern): bool => preg_match("/\b({$pattern})\b/u", $text) === 1;
        $say = fn (string $words): Found => new Found($words, 60, [$fact], steps: $ask);
        $facts = new Found(facts: [$fact, ...array_map(fn (Fact $one): Fact => new Fact("The owner answered: {$one->title}", $one->words, $link), $replies)], steps: $ask);

        if ($has('insur\w*|police|guarantee\w*|scams?|scammer|fraud\w*|liab\w*|responsib\w*|trust\w*|injur\w*|accident|disputes?|complain\w*|compensat\w*|who (is|are|owns?) the owner|(is|are) (the owner|this|it|you) (real|safe|legit\w*|honest)|security (company|guard|guards)')) {
            return new Found(self::ROLE, 95, [$fact], steps: $ask);
        }

        $same = Best::of($question, $replies, 1, self::SAME)[0] ?? null;

        if ($same !== null) {
            return new Found("{$host} answered this before: {$same->words}", 90, [$fact], steps: $ask);
        }

        $near = $this->near($text, $stay, $host);

        if ($near !== null) {
            return $near === '' ? $facts : $say($near);
        }

        // Two topics in one question go to AI, which can take both.
        if (count(preg_split('/\s+/', $text) ?: []) > 14 || $has('and')) {
            return $facts;
        }

        $clock = fn (string $time): string => Str::lower(date('g:i a', (int) strtotime($time)));
        $from = Price::from($stay);

        return match (true) {
            $has('check.?in|arriv\w*') => $say("You can arrive from {$clock($stay->arrive)}.".($stay->early_from === null ? '' : " From {$clock($stay->early_from)} is possible when {$host} says yes.")),
            $has('check.?out|leave by|leaving') => $say("Please leave by {$clock($stay->leave)}.".($stay->late_until === null ? '' : " Until {$clock($stay->late_until)} is possible when {$host} says yes.")),
            $has('bond|deposit') => $say($stay->bond === null || $stay->bond === 0 ? 'The page names no bond.' : 'The bond is $'.number_format($stay->bond).". {$host} holds it and gives it back."),
            $has('cancel\w*|refunds?') => $say('If you cancel: '.($stay->cancel === 'own' ? (string) $stay->cancel_words : (Lists::CANCEL[$stay->cancel] ?? 'the page does not say')).'. Refunds come from the owner.'),
            $has('minimum|shortest|least|one night|1 night') => $say("The shortest stay is {$stay->min_nights} ".Str::plural('night', $stay->min_nights).'.'),
            $has('price|cost|how much') && $from !== null => $say('From $'.number_format($from).' a night. Choose your days on this page, and you see the whole price.'),
            $has('how many (people|guests|persons)|sleeps?') && $stay->guests !== null => $say("It is for up to {$stay->guests} ".Str::plural('guest', $stay->guests).'.'),
            $has('bed ?rooms?') && $stay->bedrooms !== null => $say("It has {$stay->bedrooms} ".Str::plural('bedroom', $stay->bedrooms).($stay->beds === null ? '.' : " and {$stay->beds} ".Str::plural('bed', $stay->beds).'.')),
            $has('bath ?rooms?|toilets?') && $stay->baths !== null => $say("It has {$stay->baths} ".Str::plural('bathroom', $stay->baths).'.'),
            $has('park(ing)?|garage|car ?(space|park|port)s?') => $this->parking($stay, $say, $host),
            $has('smok\w*') && in_array('No smoking', $stay->features, true) => $say('No smoking, the owner says.'),
            $has('part(y|ies)') && in_array('No parties', $stay->features, true) => $say('No parties, the owner says.'),
            default => $this->feature($text, $stay, $host, $say) ?? $facts,
        };
    }

    /** What is near by. Empty words mean: AI may say what is generally known of the town. */
    private function near(string $text, Stay $stay, string $host): ?string
    {
        foreach (self::NEAR as $words => [$line, $features]) {
            if (preg_match("/\b({$words})\b/", $text) !== 1 || preg_match('/\b(far|close|near\w*|distance|walk\w*|drive|minutes?|long|where|how (do|can) (i|we) get|any|is there|are there)\b/', $text) !== 1) {
                continue;
            }

            if (isset($stay->distances[$line])) {
                return "{$line}: {$stay->distances[$line]}. {$host} says so.";
            }

            $known = array_values(array_intersect($features, $stay->features));

            return $known === [] ? '' : 'The page says: '.implode(', ', $known).". It does not say how far it is. {$host} can tell you.";
        }

        return null;
    }

    /** @param callable(string): Found $say */
    private function parking(Stay $stay, callable $say, string $host): Found
    {
        $has = array_values(array_intersect(Lists::FEATURES['Parking'], $stay->features));

        return $say(match (true) {
            $has !== [] => 'Yes. The page says: '.Str::lower(implode(', ', $has)).'.'.($stay->cars ? " For {$stay->cars} ".Str::plural('car', $stay->cars).'.' : ''),
            (int) $stay->cars > 0 => "Yes, for {$stay->cars} ".Str::plural('car', (int) $stay->cars).'.',
            default => "The page does not mention it. {$host} knows.",
        });
    }

    /** @param callable(string): Found $say */
    private function feature(string $text, Stay $stay, string $host, callable $say): ?Found
    {
        foreach (self::FEATURES as $words => $feature) {
            if (preg_match("/\b({$words})\b/", $text) === 1) {
                // No tick on a list does not mean no. We say what we know, and who knows more.
                return in_array($feature, $stay->features, true) ? $say("Yes. The page says: {$feature}.") : (preg_match("/\b({$words})\b/i", "{$stay->about} {$stay->house_rules}") === 1 ? null : $say("The page does not mention it. {$host} knows."));
            }
        }

        return null;
    }

    /** What everybody reads on the page. Never the street, the notes or what opens the door. */
    private function words(Stay $stay, string $host): string
    {
        $far = implode('; ', array_map(fn (string $line, string $words): string => "{$line}: {$words}", array_keys($stay->distances), $stay->distances));

        return implode("\n", array_filter([
            "A holiday home, called a stay. Town: {$stay->suburb} {$stay->state}. Kind: ".($stay->is_room ? 'a room in a ' : 'a whole ').Str::lower((string) $stay->kind), "First name of the owner: {$host}", "Guests: {$stay->guests}. Bedrooms: {$stay->bedrooms}. Beds: {$stay->beds}. Bathrooms: {$stay->baths}. Cars: {$stay->cars}",
            'What it has: '.implode(', ', $stay->features), $far === '' ? 'The owner does not say how far anything is from the home.' : "How far it is, from the owner: {$far}", "Arrive from {$stay->arrive}, leave by {$stay->leave}. Shortest stay: {$stay->min_nights} nights",
            $stay->bond ? "Bond: \${$stay->bond}" : null, filled($stay->house_rules) ? "House rules: {$stay->house_rules}" : null, 'If they cancel: '.($stay->cancel === 'own' ? $stay->cancel_words : (Lists::CANCEL[$stay->cancel] ?? 'not said')), "What the owner wrote: {$stay->about}",
        ]));
    }
}
