<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Reply;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Files\Contracts\FileStore;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Writes a first headline and description from the facts. An agent always checks it. */
final class Drafter
{
    private const RULES = 'You write Australian property listings in plain, warm English. Use only the facts given; never invent a feature, view, school, distance, price, return or legal claim. '
        .'Do not describe who should live there. No emojis, no capitals for effect, no "nestled" or "stunning". First line: a headline of at most 9 words, no full stop. Then a blank line. Then 110 to 150 words in 3 short paragraphs. Output nothing else.';

    private const LOOK = ' You also see photos of the home. Say only what is clearly in them, such as a stone bench, timber floors, a garden or the light. Never name a brand, a size, an age or a material that you are not sure of. Never write about people, number plates, papers or anything private in a photo. Never say that you looked at photos. What the facts say wins.';

    /** The first photos are enough, and each one costs. */
    private const PHOTOS = 6;

    /** What the button offers => what we ask for. */
    public const WAYS = [
        'tidy' => 'Correct spelling and grammar only. Keep every other word.',
        'shorter' => 'Make it about a third shorter. Keep the strongest facts.',
        'warmer' => 'Make it warmer and easier to picture, with about the same length.',
        'clearer' => 'Use plain words and short sentences, with about the same length.',
    ];

    private const IMPROVE = 'You edit Australian property listings written by an agent. Keep every fact and the agent\'s meaning. Never add a feature, view, school, distance, price, return or legal claim that is not in the text or the facts. '
        .'Do not describe who should live there. Australian spelling. No emojis. First line: the headline, at most 9 words, no full stop. Then a blank line. Then the description in paragraphs. Output nothing else.';

    public function __construct(private readonly AiDesk $desk, private readonly FileStore $files) {}

    /** @return array{headline: string, description: string, byAi: bool, left: int|null, problem: string|null} */
    public function draft(Listing $listing, User $user, ?int $agencyId, bool $isSeen = false): array
    {
        $photos = $isSeen ? $this->photos($listing) : [];
        $reply = $photos === [] ? $this->desk->ask($user, $agencyId, Task::ListingDraft, self::RULES, $this->facts($listing), 230)
            : $this->desk->ask($user, $agencyId, Task::ListingPhotos, self::RULES.self::LOOK, $this->facts($listing), 230, pictures: $photos);
        $found = $this->split($reply);

        return [...($found ?? $this->plain($listing)), 'byAi' => $found !== null, 'left' => $reply->left, 'problem' => $reply->state === 'off' ? null : $reply->problem()];
    }

    /** @return list<string> the first photos, in the size for a phone */
    private function photos(Listing $listing): array
    {
        $some = $listing->media()->where('kind', 'photo')->where('status', 'ready')->orderBy('position')->limit(self::PHOTOS)->get();

        return array_values(array_filter($some->map(fn (Media $one): ?string => $one->path === null || $one->place === null ? null : $this->files->get($one->place, "{$one->path}-m.webp"))->all()));
    }

    /** @return array{headline: string|null, description: string|null, left: int|null, problem: string|null} */
    public function improve(Listing $listing, User $user, ?int $agencyId, string $how, string $headline, string $description): array
    {
        $facts = $this->facts($listing)."\n\nThe text to improve:\n".($headline === '' ? '' : "{$headline}\n\n").$description;
        $reply = $this->desk->ask($user, $agencyId, Task::ListingImprove, self::IMPROVE.' '.self::WAYS[$how], $facts, min(1200, str_word_count($description) + 200));
        $found = $this->split($reply);

        return ['headline' => $found['headline'] ?? null, 'description' => $found['description'] ?? null, 'left' => $reply->left, 'problem' => $reply->problem() ?? ($found === null ? 'The AI did not keep the headline and text apart. Please try again.' : null)];
    }

    /** @return array{headline: string, description: string}|null */
    private function split(Reply $reply): ?array
    {
        [$headline, $description] = array_pad(preg_split('/\R\s*\R/', (string) $reply->text, 2) ?: [], 2, '');

        return trim($description) === '' ? null : ['headline' => Str::limit(trim($headline, " \t\n\r#*\""), 140, ''), 'description' => trim($description)];
    }

    private function facts(Listing $listing): string
    {
        return implode("\n", array_filter([
            'Kind: '.$listing->kind->label().', '.$listing->category.($listing->is_rental ? ', for rent' : ', for sale'),
            'Suburb: '.trim("{$listing->suburb} {$listing->state}"),
            $listing->beds === null ? null : "Bedrooms: {$listing->beds}", $listing->baths === null ? null : "Bathrooms: {$listing->baths}", $listing->cars === null ? null : "Car spaces: {$listing->cars}",
            $listing->land_m2 === null ? null : 'Land: '.number_format($listing->land_m2).' square metres', $listing->building_m2 === null ? null : 'Building: '.number_format($listing->building_m2).' square metres',
            $listing->features === [] ? null : 'Features: '.implode(', ', $listing->features),
            ($seen = $listing->media()->where(['kind' => 'photo', 'status' => 'ready'])->where('by_ai', false)->whereNotNull('caption')->orderBy('position')->limit(12)->get()->map(fn (Media $one): string => trim("{$one->room}: {$one->caption}", ': '))->all()) === [] ? null : "What the agent wrote under the photos:\n".implode("\n", $seen),
        ]));
    }

    /** Works with no AI at all, so nobody is stuck.
     * @return array{headline: string, description: string}
     */
    private function plain(Listing $listing): array
    {
        $rooms = array_filter([$listing->beds ? "{$listing->beds} bedroom".($listing->beds > 1 ? 's' : '') : null, $listing->baths ? "{$listing->baths} bathroom".($listing->baths > 1 ? 's' : '') : null, $listing->cars ? "{$listing->cars} car space".($listing->cars > 1 ? 's' : '') : null]);
        $what = Str::lower((string) ($listing->category ?? $listing->kind->label()));
        $list = Arr::join($rooms, ', ', ' and ');
        $lines = [
            "This {$what} in {$listing->suburb} is ".($listing->is_rental ? 'ready for its next tenants' : 'for sale').($list === '' ? '.' : ", with {$list}."),
            $listing->land_m2 ? 'It sits on '.number_format($listing->land_m2).' square metres of land.' : null,
            $listing->features === [] ? null : 'It has '.Str::lower(Arr::join($listing->features, ', ', ' and ')).'.',
            'Contact the agent to ask a question or to book a visit at a time that suits you.',
        ];

        return ['headline' => Str::ucfirst(($listing->beds ? "{$listing->beds}-bedroom " : '').$what." in {$listing->suburb}"), 'description' => implode("\n\n", array_filter($lines))];
    }
}
