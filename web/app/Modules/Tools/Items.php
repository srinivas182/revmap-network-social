<?php

declare(strict_types=1);

namespace App\Modules\Tools;

/** What to look at in a home, in the order in which someone walks. */
final class Items
{
    /** @var array<string, array{title: string, items: array<string, array{string, string}>}> key => name, and the question for the agent when it is bad */
    public const PARTS = [
        'street' => ['title' => 'Street', 'items' => [
            'noise' => ['Noise', 'How loud is the street in the evening and at the weekend?'], 'parking' => ['Parking', 'How many cars can park here, and does it need a permit?'],
            'neighbours' => ['Next door', 'Is anything planned next door, such as a new building?'], 'walk' => ['Shops and transport', 'How do people here get to the shops and the train?'],
        ]],
        'front' => ['title' => 'Outside', 'items' => [
            'roof' => ['Roof and gutters', 'How old is the roof, and when was it last repaired?'], 'walls' => ['Walls and paint', 'When was the outside last painted or repaired?'],
            'garden' => ['Garden and fences', 'Who paid for the fences, and are they on the line?'], 'garage' => ['Garage and shed', 'Do the garage and the shed have a permit?'],
        ]],
        'rooms' => ['title' => 'Rooms', 'items' => [
            'kitchen' => ['Kitchen', 'How old are the kitchen and its machines, and which ones stay?'], 'living' => ['Living room', 'What is under the floor in the living room?'],
            'bedrooms' => ['Bedrooms', 'Do all bedrooms count as bedrooms in the plans?'], 'bathrooms' => ['Bathrooms', 'When was the bathroom made, and was it sealed against water by a professional?'],
            'laundry' => ['Laundry', 'Where do the machines go, and is there a drain?'], 'storage' => ['Storage', 'Is there more storage, such as a roof space or a cage?'],
        ]],
        'bones' => ['title' => 'Structure', 'items' => [
            'cracks' => ['Cracks', 'Is there a building report about the cracks?'], 'damp' => ['Damp and smell', 'Was there ever water, damp or mould in the home?'],
            'floors' => ['Floors are level', 'Was the home ever restumped, or did the ground move?'], 'windows' => ['Windows and doors', 'Do all windows and doors close and lock?'],
            'water' => ['Water and taps', 'How old are the pipes and the hot water?'], 'power' => ['Power', 'When was the wiring last checked, and is there a safety switch?'], 'warm' => ['Heating and cooling', 'What does it cost to heat and cool the home in a year?'],
        ]],
        'feel' => ['title' => 'Feeling', 'items' => [
            'light' => ['Light', 'Which rooms get the sun in winter?'], 'plan' => ['The way it is laid out', 'Can a wall go, and is it one that holds the roof?'], 'home' => ['It feels like home', 'Why do the owners sell?'],
        ]],
    ];

    /** @return array<string, array{string, string}> */
    public static function all(): array
    {
        return array_merge([], ...array_values(array_map(fn (array $part): array => $part['items'], self::PARTS)));
    }

    /**
     * From 0 to 100: good counts whole, okay half.
     *
     * @param  array<string, array{mark?: string|null, note?: string|null}>  $items
     */
    public static function score(array $items): ?int
    {
        $marks = array_filter(array_map(fn (array $one): ?string => $one['mark'] ?? null, $items));

        return $marks === [] ? null : (int) round(array_sum(array_map(fn (string $mark): float => ['good' => 1.0, 'okay' => 0.5][$mark] ?? 0.0, $marks)) / count($marks) * 100);
    }
}
