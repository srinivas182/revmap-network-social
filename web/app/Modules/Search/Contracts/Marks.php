<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

/**
 * The features people can tick, each with its own place in one number.
 * One number fits in the search index, so a search with five ticks is as quick as a search with none.
 * Add new names at the end only, because the places are stored. There is room for 31.
 */
final class Marks
{
    public const NAMES = ['Air conditioning', 'Heating', 'Solar panels', 'Built-in robes', 'Dishwasher', 'Study', 'Second living area', 'Outdoor entertaining', 'Fenced yard', 'Pool', 'Shed', 'Garage', 'Balcony', 'Ensuite', 'Fireplace', 'Pets allowed'];

    /** @param  list<string>  $features */
    public static function of(array $features): int
    {
        $marks = 0;

        foreach (array_intersect(self::NAMES, $features) as $place => $_) {
            $marks |= 1 << $place;
        }

        return $marks;
    }
}
