<?php

declare(strict_types=1);

namespace App\Modules\Tools;

/**
 * What to look at in a home, in the order in which someone walks. Most of it is the list of Wes (1 January 2027), with a few things
 * of our own that cost a buyer a lot later: power, pipes, warmth, the way it is laid out.
 * Each has a question, a short name, how much it counts (3 is hard and expensive to change), what the best and the worst look like, and what to ask the agent.
 */
final class Items
{
    public const MARKS = [1 => 'Poor', 2 => 'Weak', 3 => 'Okay', 4 => 'Good', 5 => 'Great'];

    /** Nobody can see the pipes, and not every home has a pool. Both count for nothing. */
    public const SKIPS = ['unknown' => 'Not sure', 'none' => 'Not here'];

    /** What a check of before December 2026 said, in five levels. A phone that was offline may still send it. */
    public const BEFORE = ['good' => 4, 'okay' => 3, 'bad' => 2];

    public const MOST_ROOMS = 15;

    /** @var array<string, array{title: string, items: array<string, array{string, string, int, string, string, string}>}> */
    public const PARTS = [
        'street' => ['title' => 'From the street', 'items' => [
            'noise' => ['How is the street?', 'Street', 3, 'Quiet, tidy, easy to park', 'Busy road, noise, hard to park', 'How loud is the street in the evening and at the weekend?'],
            'light' => ['Does it get the sun?', 'Sun', 3, 'Sun in the living area all day', 'Dark and cold inside', 'Which rooms get the sun in winter?'],
            'land' => ['How is the land?', 'Land', 2, 'Flat, with space to use', 'Steep, or a difficult shape', 'Is there room to extend, and may I?'],
            'damp' => ['Any sign of water?', 'Water', 3, 'High and dry, no marks', 'Low ground, or water marks', 'Was there ever water, damp or mould in or under the home?'],
            'cracks' => ['Does it stand straight?', 'Walls and cracks', 3, 'Straight roof, no cracks', 'The roof sinks, or walls crack', 'Is there a building report about the cracks?'],
            'trees' => ['And the trees?', 'Trees', 1, 'Easy care, far from the house', 'Big trees close to the walls', 'Is one of the trees protected, and did roots ever reach the pipes?'],
            'parking' => ['Can you park and walk in?', 'Parking', 2, 'Wide drive, easy entry', 'Steep, tight or no parking', 'How many cars can park here, and does it need a permit?'],
            'privacy' => ['Is it private?', 'Privacy', 2, 'Nobody looks in', 'Neighbours look right in', 'Can something be built that looks into the garden?'],
            'fences' => ['Fences and garden walls?', 'Fences', 2, 'Strong and cared for', 'They lean or crack', 'Are the fences on the line, and who pays for a new one?'],
            'home' => ['Does it feel like home?', 'Feeling', 1, 'You want to stay', 'You want to leave', 'Why do the owners sell?'],
        ]],
        'rooms' => ['title' => 'Rooms', 'items' => [
            'hall' => ['How is the entry?', 'Entry', 1, 'Wide, bright, room for coats', 'Narrow and dark', 'Is the front door safe, and who has keys?'],
            'living' => ['How is the living room?', 'Living room', 2, 'Big enough, bright, warm', 'Small, dark or worn', 'What is under the floor in the living room?'],
            'kitchen' => ['How is the kitchen?', 'Kitchen', 3, 'New, with space to work', 'Old, small or broken', 'How old are the kitchen and its machines, and which ones stay?'],
            'dining' => ['Is there a good place to eat?', 'Dining', 1, 'Your table fits, near the kitchen', 'No real place for a table', 'Does a table for six fit here?'],
            'bathrooms' => ['How are the bathrooms?', 'Bathrooms', 3, 'Clean, dry, good taps', 'Mould, leaks or old tiles', 'When was the bathroom made, and was it sealed against water by a professional?'],
            'main' => ['How is the main bedroom?', 'Main bedroom', 2, 'Quiet, with room for a wardrobe', 'Small, loud or dark', 'Which side is quiet at night?'],
            'bedrooms' => ['And the other bedrooms?', 'Other bedrooms', 2, 'A bed and a desk fit', 'Too small, or no window', 'Do all bedrooms count as bedrooms in the plans?'],
            'laundry' => ['How is the laundry?', 'Laundry', 1, 'Space and a drain', 'No place for the machines', 'Where do the machines go, and is there a drain?'],
            'storage' => ['Is there enough storage?', 'Storage', 1, 'Cupboards in most rooms', 'Nowhere to put things', 'Is there more storage, such as a roof space or a cage?'],
            'plan' => ['Is it laid out well?', 'Layout', 2, 'Rooms are where you want them', 'You walk through one room to get to another', 'Can a wall go, and is it one that holds the roof?'],
        ]],
        'bones' => ['title' => 'Building', 'items' => [
            'roof' => ['How is the roof?', 'Roof', 3, 'Straight, clean, no gaps', 'Broken tiles or rust', 'How old is the roof, and when was it last repaired?'],
            'gutters' => ['Gutters and downpipes?', 'Gutters', 2, 'Whole, and they lead away', 'Rust, leaks or plants in them', 'Where does the rain water go?'],
            'walls' => ['How are the outside walls?', 'Outside walls', 2, 'Sound and painted', 'Rot, holes or loose paint', 'When was the outside last painted or repaired?'],
            'floors' => ['Are the floors level?', 'Floors', 3, 'Level, no soft spots', 'They slope or move', 'Was the home ever restumped, or did the ground move?'],
            'windows' => ['How are the windows?', 'Windows', 2, 'They open, close and lock', 'Stuck, rotten or broken', 'Do all windows close and lock, and is there double glass?'],
            'doors' => ['And the doors?', 'Doors', 1, 'They close and lock well', 'They stick or do not lock', 'Do all outside doors lock?'],
            'eaves' => ['Under the edge of the roof?', 'Eaves', 1, 'Clean and dry', 'Stains, holes or nests', 'Was there ever a leak under the roof?'],
            'chimney' => ['How is the chimney?', 'Chimney', 1, 'Straight and sealed', 'It leans or has gaps', 'When was the chimney last cleaned and checked?'],
            'water' => ['Do the taps run well?', 'Pipes and hot water', 2, 'Strong, warm soon, clear', 'Weak, brown or noisy', 'How old are the pipes and the hot water?'],
            'power' => ['How is the power?', 'Power', 3, 'New board, enough sockets', 'Old board or loose sockets', 'When was the wiring last checked, and is there a safety switch?'],
            'warm' => ['Is it warm and cool enough?', 'Heating and cooling', 2, 'Good heating and cooling', 'None, or very old', 'What does it cost to heat and cool the home in a year?'],
        ]],
        'around' => ['title' => 'Around the home', 'items' => [
            'paths' => ['Driveway and paths?', 'Driveway', 1, 'Even and firm', 'Broken or slippery', 'Who looks after the driveway?'],
            'garden' => ['How is the garden?', 'Garden', 1, 'Green, easy to look after', 'Wild, bare or a lot of work', 'How much work is the garden in a month?'],
            'deck' => ['How is the deck or patio?', 'Deck or patio', 1, 'Firm, dry, good size', 'Soft boards or loose rails', 'Does the deck have a permit?'],
            'pergola' => ['Pergola or verandah?', 'Pergola', 1, 'Sound, gives shade', 'Rot, or it moves', 'Does the pergola have a permit?'],
            'garage' => ['Garage or carport?', 'Garage', 1, 'Dry, and your car fits', 'Too small, or it leaks', 'Does the garage have a permit, and how high is the door?'],
            'shed' => ['Is there a good shed?', 'Shed', 1, 'Dry and locks', 'Rust or about to fall', 'Does the shed stay, and does it have a permit?'],
            'pool' => ['How is the pool or spa?', 'Pool or spa', 2, 'Clean, with a safe fence', 'Cracks, or no proper fence', 'Is there a pool safety certificate, and until when?'],
            'drains' => ['Does the rain run away?', 'Drains', 2, 'No puddles, clear drains', 'Puddles or blocked drains', 'Where does the garden stay wet after rain?'],
            'next' => ['What is next door?', 'Next door', 2, 'Quiet, cared for', 'Empty, loud or a building site', 'Is anything planned next door, such as a new building?'],
            'walk' => ['Shops and transport?', 'Shops and transport', 2, 'You can walk there', 'You need a car for everything', 'How do people here get to the shops and the train?'],
        ]],
    ];

    /** What people say matters to them => the things that answer it. */
    public const TASTES = ['quiet' => ['Quiet', ['noise', 'next']], 'sun' => ['Sun', ['light']], 'kitchen' => ['Kitchen', ['kitchen']], 'bathrooms' => ['Bathrooms', ['bathrooms']], 'bedrooms' => ['Bedrooms', ['main', 'bedrooms']], 'garden' => ['Garden', ['garden', 'land', 'deck']], 'building' => ['Building', ['cracks', 'damp', 'roof', 'floors', 'power']], 'parking' => ['Parking', ['parking', 'garage']], 'privacy' => ['Privacy', ['privacy']], 'place' => ['Shops and transport', ['walk']]];

    /** @return array<string, array{string, string, int, string, string, string}> */
    public static function all(): array
    {
        static $all;

        return $all ??= array_merge([], ...array_values(array_map(fn (array $part): array => $part['items'], self::PARTS)));
    }

    /** "room-3" is a room that the buyer added. It counts among the rooms. */
    public static function isOwnRoom(string $key): bool
    {
        return preg_match('/^room-\d{1,2}$/', $key) === 1;
    }

    public static function mark(mixed $mark): int|string|null
    {
        $mark = is_string($mark) ? (self::BEFORE[$mark] ?? $mark) : $mark;

        return is_numeric($mark) && (int) $mark >= 1 && (int) $mark <= 5 ? (int) $mark : (is_string($mark) && isset(self::SKIPS[$mark]) ? $mark : null);
    }

    /**
     * From 1 to 5, with one digit. What is hard to change counts up to three times.
     *
     * @param  array<string, array<string, mixed>>  $items
     */
    public static function score(array $items): ?float
    {
        $sum = $all = 0;

        foreach ($items as $key => $one) {
            if (is_int($one['mark'] ?? null)) {
                $weight = self::all()[$key][2] ?? 1;
                $sum += $one['mark'] * $weight;
                $all += $weight;
            }
        }

        return $all === 0 ? null : round($sum / $all, 1);
    }

    /**
     * @param  array<string, array<string, mixed>>  $items
     * @return array<string, array<string, mixed>>
     */
    public static function inPart(string $part, array $items): array
    {
        return array_filter($items, fn (string $key): bool => isset(self::PARTS[$part]['items'][$key]) || ($part === 'rooms' && self::isOwnRoom($key)), ARRAY_FILTER_USE_KEY);
    }

    /**
     * What is poor or weak, the hardest to change first.
     *
     * @param  array<string, array<string, mixed>>  $items
     * @return list<string>
     */
    public static function bad(array $items): array
    {
        $bad = array_filter($items, fn (array $one): bool => is_int($one['mark'] ?? null) && $one['mark'] <= 2);
        uksort($bad, fn (string $one, string $two): int => [(self::all()[$two][2] ?? 1), $bad[$one]['mark']] <=> [(self::all()[$one][2] ?? 1), $bad[$two]['mark']]);

        return array_keys($bad);
    }

    /**
     * How the home does on each thing that may matter to someone.
     *
     * @param  array<string, array<string, mixed>>  $items
     * @return array<string, float|null>
     */
    public static function tastes(array $items): array
    {
        return array_map(fn (array $taste): ?float => self::score(array_intersect_key($items, array_flip($taste[1]))), self::TASTES);
    }

    /** @param array<string, array<string, mixed>> $items */
    public static function name(string $key, array $items): string
    {
        return self::all()[$key][1] ?? (trim((string) ($items[$key]['name'] ?? '')) ?: 'Room');
    }
}
