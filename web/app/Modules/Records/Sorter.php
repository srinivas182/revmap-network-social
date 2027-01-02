<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Platform\Features\Features;
use Illuminate\Support\Collection;

/**
 * Puts new photos of a home into their rooms (Wes, 2 January 2027). AI looks only after the owner said so, and it sees the photos
 * and plain words such as "Bedroom 2": no address, and no name that somebody gave a room. Everybody can move a photo afterwards.
 */
final readonly class Sorter
{
    public const SWITCH = 'records.photo-rooms';

    /** At once: enough to see that three photos show one kitchen, and quick enough to wait for. */
    public const MOST = 8;

    private const FRONT = 'Front of the home';

    private const RULES = 'You look at photos of one home in Australia, to put each one into its room. Answer with JSON only, no other text: a list with one string for each photo, in the same order. '
        .'Each string is exactly one of these: %s. Photos of the same room get the same string. Different bedrooms or bathrooms get different numbers. Use Other when you are not sure, or when it is not a photo of a home.';

    public function __construct(private AiDesk $desk, private Features $features) {}

    public function isOn(): bool
    {
        return $this->features->enabled(self::SWITCH);
    }

    /**
     * @param  Collection<int, Photo>  $photos  that have no room
     * @return int how many got a place
     */
    public function sort(Record $record, Collection $photos): int
    {
        $photos = $photos->take(self::MOST)->values();

        if (! $this->isOn() || $photos->isEmpty()) {
            return 0;
        }

        $rooms = self::plain($record->rooms);
        $names = [self::FRONT, ...array_keys($rooms), ...array_diff(Lists::ROOMS, array_keys($rooms)), 'Other'];
        $text = $this->desk->free(Task::PhotoRooms, sprintf(self::RULES, implode(', ', $names)), 'Photos: '.$photos->count(), 15 * $photos->count(), array_values($photos->map(fn (Photo $one): string => $one->bytes(true))->all()));
        $read = $text === null ? null : json_decode((string) preg_replace('/^[^\[]*|[^\]]*$/', '', $text), true);

        // An answer for another number of photos would put the kitchen into the bath.
        if (! is_array($read) || count($read) !== $photos->count()) {
            return 0;
        }

        $placed = 0;

        foreach ($photos as $at => $photo) {
            $name = $read[$at] ?? null;

            if (! is_string($name) || $name === 'Other' || ! in_array($name, $names, true)) {
                continue;
            }

            $room = $name === self::FRONT ? null : ($rooms[$name] ?? $rooms[$name] = $record->addRoom($name));
            $placed += (int) ($name === self::FRONT || $room !== null);
            ($name === self::FRONT || $room !== null) && $photo->placeIn($room, true);
        }

        return $placed;
    }

    /**
     * Rooms by a plain name. A name that somebody typed stays with us.
     *
     * @param  Collection<int, Room>  $rooms
     * @return array<string, Room|null>
     */
    private static function plain(Collection $rooms): array
    {
        $plain = [];

        foreach ($rooms->whereIn('kind', Lists::ROOMS) as $one) {
            $isNumbered = $one->name !== null && preg_match('/^'.preg_quote($one->kind, '/').' \d{1,2}$/', $one->name) === 1;
            $name = $isNumbered ? (string) $one->name : $one->kind;

            for ($at = 2; isset($plain[$name]); $at++) {
                $name = "{$one->kind} {$at}";
            }

            $plain[$name] = $one;
        }

        return $plain;
    }
}
