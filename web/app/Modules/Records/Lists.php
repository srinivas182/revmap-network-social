<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Modules\Listings\Contracts\Kind;

/** What someone can choose, from the form of Wes (1 January 2027). Every box also takes words of their own. */
final class Lists
{
    public const ROOMS = ['Entrance', 'Living', 'Dining', 'Kitchen', "Butler's pantry", 'Primary bedroom', 'Bedroom', 'Ensuite', 'Bathroom', 'Powder room', 'Laundry', 'Study', 'Theatre', 'Rumpus', 'Hallway', 'Stairwell', 'Walk-in robe', 'Garage', 'Alfresco', 'Balcony', 'Deck', 'Office', 'Boardroom', 'Storage'];

    /** The first rooms of an office or a shop */
    public const SHOP = [['Entrance', null], ['Office', null], ['Boardroom', null], ['Kitchen', null], ['Bathroom', null], ['Storage', null]];

    /** Rooms where benches and machines stand. */
    public const WET = ['Kitchen', "Butler's pantry", 'Laundry', 'Bathroom', 'Ensuite', 'Powder room'];

    public const CHOICES = [
        'floor' => ['Polished tile', 'Matte tile', 'Timber', 'Engineered timber', 'Carpet', 'Vinyl plank', 'Laminate', 'Polished concrete'],
        'walls' => ['Painted plaster', 'Plaster', 'Full height tile', 'Half height tile', 'Feature panel', 'Exposed brick'],
        'ceiling' => ['Painted plaster', 'Plaster', 'Timber', 'Decorative', 'Exposed beams'],
        'bench' => ['Engineered stone', 'Natural stone', 'Laminate', 'Timber', 'Stainless steel', 'Concrete'],
        'window_type' => ['Aluminium', 'Timber', 'uPVC'],
        'window_cover' => ['Curtains and sheers', 'Curtains', 'Sheers', 'Roller blinds', 'Venetians', 'Plantation shutters', 'None'],
        'heating' => ['Reverse cycle', 'Ducted heating', 'Split system', 'Evaporative cooling', 'Ceiling fan', 'Underfloor heating', 'None'],
        'power' => ['Electric', 'Gas', 'Induction', 'Dual fuel'],
        'hot_water' => ['Gas instantaneous', 'Gas storage', 'Electric storage', 'Electric heat pump', 'Solar', 'Solar with gas boost', 'Solar with electric boost'],
        'thing' => ['Oven', 'Cooktop', 'Range hood', 'Dishwasher', 'Fridge', 'Microwave', 'Washing machine', 'Dryer', 'Air conditioner', 'Heater', 'Hot water unit', 'Television', 'Coffee machine'],
    ];

    public const PLANS = ['keep' => 'Keep it', 'sell' => 'Sell it', 'lease' => 'Lease it'];

    /** @return list<string> types of a commercial place, without the ones that a home has too */
    public static function commercial(): array
    {
        return array_values(array_diff(Kind::Commercial->categories(), ['Other', 'Land / Development', 'Commercial farming']));
    }

    /**
     * The rooms to start with, so nobody begins with an empty page.
     *
     * @return list<array{string, string|null}> kind and name
     */
    public static function first(?int $beds, ?int $baths): array
    {
        $rooms = [['Entrance', null], ['Living', null], ['Kitchen', null], ['Dining', null], ['Primary bedroom', null]];

        for ($at = 2; $at <= min(8, $beds ?? 1); $at++) {
            $rooms[] = ['Bedroom', "Bedroom {$at}"];
        }

        for ($at = 1; $at <= max(1, min(5, $baths ?? 1)); $at++) {
            $rooms[] = ['Bathroom', $at === 1 ? null : "Bathroom {$at}"];
        }

        return [...$rooms, ['Laundry', null]];
    }
}
