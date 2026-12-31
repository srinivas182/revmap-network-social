<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Inspections\Contracts\Viewing;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Answers\Asker;
use App\Platform\Answers\Fact;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;
use App\Platform\Support\HomeTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Questions about the home on the screen. Only what the public page says, in the time zone of the home. */
final readonly class HomeAnswers implements ProvidesAnswers
{
    /** Words people use => the feature on a listing. */
    private const FEATURES = ['pool' => 'Pool', 'shed' => 'Shed', 'solar' => 'Solar panels', 'study|home office' => 'Study', 'air ?con\w*|cooling' => 'Air conditioning', 'heating' => 'Heating', 'fire ?place' => 'Fireplace', 'pets?|dogs?|cats?' => 'Pets allowed', 'balcony' => 'Balcony', 'en ?suite' => 'Ensuite', 'dish ?washer' => 'Dishwasher', 'robes?|wardrobes?' => 'Built-in robes', 'fenced?|fence' => 'Fenced yard', 'alfresco|outdoor entertaining' => 'Outdoor entertaining', 'garage' => 'Garage'];

    public function __construct(private PublicHomes $homes, private Viewing $viewing, private Features $features) {}

    public function about(): string
    {
        return 'home';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        $home = $asker->home === null ? null : $this->homes->find($asker->home);
        $page = $home === null ? null : $this->homes->page($home->id);
        $text = Str::lower($question);

        // "What does it cost to list a home?" is not about this one.
        if ($home === null || $page === null || preg_match('/\b(list (my|a)|sell (my|a)|advertis\w*|packages?|your (site|fee|fees)|social real estate|sre|crm|account)\b/', $text) === 1) {
            return null;
        }

        $offers = $this->viewing->offers($asker->user, $home->id);
        $ask = $page['ended'] || ! $this->features->enabled('leads.on', $asker->user) || ($home->agentId === null && $home->agencyId === null) ? [] : [['kind' => 'ask', 'label' => 'Ask the agent']];
        $book = $offers['private'] || ($offers['open'] && $page['visits'] !== []) ? [['kind' => 'book', 'label' => 'Book a visit']] : [];
        $zone = HomeTime::zone($home->state);
        $times = $offers['hidden'] ? [] : array_values(array_map(fn (array $one): string => CarbonImmutable::parse($one['start'])->setTimezone($zone)->format('l j F, g:i a').' to '.CarbonImmutable::parse($one['end'])->setTimezone($zone)->format('g:i a'), array_slice($page['visits'], 0, 4)));
        $fact = new Fact((string) $home->card['address'], $this->words($home, $page, $times), "/property/{$page['slug']}");
        $has = fn (string $pattern): bool => preg_match("/\b({$pattern})\b/", $text) === 1;
        // The first that fits wins. Two topics in one question go to AI, which can take both.
        $say = fn (string $words): Found => new Found($words, 60, [$fact], steps: $ask);

        if (count(preg_split('/\s+/', $text) ?: []) > 14 || $has('and')) {
            return new Found(facts: [$fact], steps: $ask);
        }

        return match (true) {
            $has('open|inspect\w*|visit|viewing|see (it|this|the (home|house|place|property|unit))|look at (it|this)|come and see') => new Found($offers['hidden'] && $offers['open'] && $page['visits'] !== [] ? 'Yes, an inspection is planned. Press “Book a visit” to see the times. You sign in first, and that is free.' : ($times === [] ? 'The listing gives no open time now.'.($book === [] ? '' : ' You can ask for a time that suits you.') : 'You can see it at '.(count($times) === 1 ? 'this time.' : 'these times.')), 60, [$fact], $times, steps: [...$book, ...$ask]),
            $has('auction') => $say($page['auction'] === null ? 'The listing names no auction.' : 'The auction is '.CarbonImmutable::parse($page['auction'])->setTimezone($zone)->format('l j F, g:i a').'.'),
            $has('bond') => $say($page['bond'] === null ? 'The listing does not name the bond.' : 'The bond is $'.number_format((int) $page['bond']).'.'),
            $has('council|rates|strata|body corporate|water bill') => new Found(facts: [$fact], steps: $ask),
            $has('price|cost|how much|asking|guide|rent') => $say("The listing says: {$home->card['price']}."),
            $has('land|block|lot size|how big') && $home->land !== null => $say('The land is '.number_format($home->land).' m².'),
            $has('bed ?rooms?|beds') && $home->beds !== null => $say("It has {$home->beds} ".Str::plural('bedroom', $home->beds).'.'),
            $has('bath ?rooms?|baths?') && $home->baths !== null => $say("It has {$home->baths} ".Str::plural('bathroom', $home->baths).'.'),
            $has('park(ing)?|car ?(space|park|port)s?|cars') && $home->cars !== null => $say("It has {$home->cars} ".Str::plural('car space', $home->cars).'.'),
            $has('available|move in|free from') && $page['available'] !== null => $say('It is available from '.CarbonImmutable::parse($page['available'])->format('j F Y').'.'),
            default => $this->feature($text, $home, $say) ?? new Found(facts: [$fact], steps: $ask),
        };
    }

    /** @param callable(string): Found $say */
    private function feature(string $text, PublicHome $home, callable $say): ?Found
    {
        foreach (self::FEATURES as $words => $feature) {
            if (preg_match("/\b({$words})\b/", $text) === 1) {
                // No tick on a list does not mean no. We say what we know, and who knows more.
                return in_array($feature, $home->features, true) ? $say("Yes, the listing says: {$feature}.") : (preg_match("/\b({$words})\b/i", $home->words) === 1 ? null : $say('The listing does not mention it. Ask the agent to be sure.'));
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  list<string>  $times
     */
    private function words(PublicHome $home, array $page, array $times): string
    {
        return implode("\n", array_filter([
            "Address: {$home->card['address']}", "Kind: {$home->category}. Status: {$home->card['statusLabel']}. Price: {$home->card['price']}",
            $home->beds === null ? null : "Bedrooms: {$home->beds}", $home->baths === null ? null : "Bathrooms: {$home->baths}", $home->cars === null ? null : "Car spaces: {$home->cars}", $home->land === null ? null : 'Land: '.number_format($home->land).' square metres', $page['building'] === null ? null : 'Building: '.number_format((int) $page['building']).' square metres',
            $home->features === [] ? null : 'Features: '.implode(', ', $home->features), $times === [] ? 'No open time is listed.' : 'Open times: '.implode('; ', $times),
            $page['bond'] === null ? null : 'Bond: $'.number_format((int) $page['bond']), $page['available'] === null ? null : 'Available from '.CarbonImmutable::parse($page['available'])->format('j F Y'), "What the agent wrote: {$home->words}",
        ]));
    }
}
