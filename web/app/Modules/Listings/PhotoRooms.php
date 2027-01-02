<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Files\Contracts\FileStore;

/**
 * Looks at new photos of a home and says which room each one shows (Wes, 2 January 2027). The agent can change each name, and
 * a name that a person chose is never touched. AI sees the photos only: no address, no names.
 */
final readonly class PhotoRooms
{
    public const NAMES = ['Front', 'Living room', 'Kitchen', 'Dining', 'Main bedroom', 'Bedroom', 'Bathroom', 'Ensuite', 'Laundry', 'Study', 'Hallway', 'Outdoor area', 'Garden', 'Pool', 'Garage', 'View', 'From above', 'Land', 'Office', 'Shop floor', 'Warehouse', 'Other'];

    /** Small pictures, a few at a time: enough to know a kitchen, and each one costs. */
    private const MOST = 8;

    private const RULES = 'You look at photos of one property for sale or rent in Australia. Answer with JSON only, no other text: a list with one object for each photo, in the same order: {"room": "", "words": ""}. '
        .'"room" is exactly one of these: %s. Use Other when you are not sure. "words" is one plain sentence of at most 18 words about what is clearly in the photo, such as benches, floors, windows or light. '
        .'Never name a brand, a size, an age or a material that you are not sure of. Never write about people, number plates, papers, screens or anything private. Leave "words" empty when there is nothing to say.';

    public function __construct(private AiDesk $desk, private FileStore $files) {}

    /** @return int how many photos got a name */
    public function name(Listing $listing): int
    {
        $named = 0;
        $new = $listing->media()->where(['kind' => 'photo', 'status' => 'ready'])->whereNull('room')->orderBy('position')->limit(40)->get();

        foreach ($new->chunk(self::MOST) as $some) {
            $pictures = [];

            foreach ($some as $one) {
                $bytes = $one->path === null || $one->place === null ? null : $this->files->get($one->place, "{$one->path}-s.webp");
                $bytes === null || $pictures[$one->id] = $bytes;
            }

            $text = $pictures === [] ? null : $this->desk->free(Task::PhotoRooms, sprintf(self::RULES, implode(', ', self::NAMES)), 'Photos: '.count($pictures), 60 * count($pictures), array_values($pictures));
            $read = $text === null ? null : json_decode((string) preg_replace('/^[^\[]*|[^\]]*$/', '', $text), true);

            // An answer for another number of photos would put the kitchen under the pool.
            if (! is_array($read) || count($read) !== count($pictures)) {
                continue;
            }

            foreach (array_keys($pictures) as $at => $id) {
                $room = $read[$at]['room'] ?? null;
                $words = $read[$at]['words'] ?? null;

                // Somebody may have chosen a name while AI was looking.
                $named += ! in_array($room, self::NAMES, true) ? 0 : $listing->media()->whereKey($id)->whereNull('room')->update(['room' => $room, 'by_ai' => true, 'hint' => is_string($words) && trim($words) !== '' ? mb_substr(trim(strip_tags($words)), 0, 300) : null]);
            }
        }

        return $named;
    }
}
