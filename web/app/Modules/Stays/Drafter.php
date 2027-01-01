<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Reply;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Files\Contracts\FileStore;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Writes a first name and text for a stay. The owner always reads it. The street, names and notes never go to AI. */
final readonly class Drafter
{
    public const WAYS = ['tidy' => 'Correct spelling and grammar only. Keep every other word.', 'shorter' => 'Make it about a third shorter. Keep the strongest facts.', 'warmer' => 'Make it warmer and easier to picture, with about the same length.', 'clearer' => 'Use plain words and short sentences, with about the same length.'];

    private const RULES = 'You write about Australian holiday homes in plain, warm English. Use only the facts given; never invent a feature, view, distance, price or rule. Do not describe who should stay there. No emojis, no capitals for effect, no "nestled" or "stunning". '
        .'First line: a name for the home of at most 7 words and 55 letters, no full stop. Then a blank line. Then the text, in 1 to 3 short paragraphs. Say each fact once and stop: with few facts 40 words are enough, and never more than 120. Output nothing else.';

    private const LOOK = ' You also see photos. Say only what is clearly in them. Never name a brand, a size or an age. Never write about people, number plates, papers or anything private. Never say that you looked at photos. What the facts say wins.';

    private const IMPROVE = 'You edit the text of an Australian holiday home, written by its owner. Keep every fact. Never add a feature, view, distance, price or rule that is not in the text or the facts. Australian spelling. No emojis. First line: the name of the home, at most 55 letters. Then a blank line. Then the text. Output nothing else.';

    public function __construct(private AiDesk $desk, private FileStore $files) {}

    /** @return array{headline: string, description: string, byAi: bool, left: int|null, problem: string|null} */
    public function draft(Stay $stay, User $user, bool $isSeen): array
    {
        $photos = $isSeen ? array_values(array_filter($stay->photos->take(6)->map(fn (Photo $one): ?string => $this->files->get($one->place, "{$one->path}-s.webp"))->all())) : [];
        $reply = $photos === [] ? $this->desk->ask($user, null, Task::ListingDraft, self::RULES, $this->facts($stay), 190) : $this->desk->ask($user, null, Task::ListingPhotos, self::RULES.self::LOOK, $this->facts($stay), 190, pictures: $photos);
        $found = $this->split($reply);

        return [...($found ?? $this->plain($stay)), 'byAi' => $found !== null, 'left' => $reply->left, 'problem' => $reply->state === 'off' ? null : $reply->problem()];
    }

    /** @return array{headline: string|null, description: string|null, left: int|null, problem: string|null} */
    public function improve(Stay $stay, User $user, string $how, string $title, string $about): array
    {
        $reply = $this->desk->ask($user, null, Task::ListingImprove, self::IMPROVE.' '.self::WAYS[$how], $this->facts($stay)."\n\nThe text to improve:\n{$title}\n\n{$about}", min(900, str_word_count($about) + 150));
        $found = $this->split($reply);

        return ['headline' => $found['headline'] ?? null, 'description' => $found['description'] ?? null, 'left' => $reply->left, 'problem' => $reply->problem() ?? ($found === null ? 'The AI did not keep the name and the text apart. Please try again.' : null)];
    }

    /** @return array{headline: string, description: string}|null */
    private function split(Reply $reply): ?array
    {
        [$title, $about] = array_pad(preg_split('/\R\s*\R/', (string) $reply->text, 2) ?: [], 2, '');

        return trim($about) === '' ? null : ['headline' => rtrim(Str::limit(trim($title, " \t\n\r#*\""), 60, ''), '. '), 'description' => trim($about)];
    }

    private function facts(Stay $stay): string
    {
        return implode("\n", array_filter([
            'Kind: '.($stay->kind ?? 'Home').($stay->is_room ? ', guests get a room in it' : ', guests get the whole place'), $stay->suburb === null ? null : "Town: {$stay->suburb} {$stay->state}",
            $stay->guests === null ? null : "Guests: {$stay->guests}", $stay->bedrooms === null ? null : "Bedrooms: {$stay->bedrooms}", $stay->beds === null ? null : "Beds: {$stay->beds}", $stay->baths === null ? null : "Bathrooms: {$stay->baths}", $stay->features === [] ? null : 'It has: '.implode(', ', $stay->features),
        ]));
    }

    /**
     * Works with no AI at all, so nobody is stuck.
     *
     * @return array{headline: string, description: string}
     */
    private function plain(Stay $stay): array
    {
        $kind = Str::lower($stay->kind ?? 'home');
        $best = array_slice(array_intersect(['Pool', 'Hot tub', 'Beach access', 'Ocean view', 'Open fireplace', 'Waterfront', 'Mountain view', 'Fire pit', 'Pets allowed'], $stay->features), 0, 1)[0] ?? null;

        return ['headline' => Str::limit(Str::ucfirst($kind).($best === null ? '' : ' with '.Str::lower($best)).($stay->suburb === null ? '' : " in {$stay->suburb}"), 60, ''), 'description' => implode("\n\n", array_filter([
            "This {$kind}".($stay->suburb === null ? '' : " in {$stay->suburb}").' has room for '.($stay->guests ?? 2).' guests'.($stay->bedrooms ? ", with {$stay->bedrooms} ".Str::plural('bedroom', $stay->bedrooms) : '').'.',
            $stay->features === [] ? null : 'It has '.Str::lower(Arr::join(array_slice($stay->features, 0, 10), ', ', ' and ')).'.', "You arrive from {$stay->arrive} and leave by {$stay->leave}.",
        ]))];
    }
}
