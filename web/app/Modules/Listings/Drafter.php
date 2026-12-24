<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Assistant\Contracts\Writer;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Writes a first headline and description from the facts. An agent always checks it. */
final class Drafter
{
    private const RULES = 'You write Australian property listings in plain, warm English. Use only the facts given; never invent a feature, view, school, distance, price, return or legal claim. '
        .'Do not describe who should live there. No emojis, no capitals for effect, no "nestled" or "stunning". First line: a headline of at most 9 words, no full stop. Then a blank line. Then 110 to 150 words in 3 short paragraphs. Output nothing else.';

    public function __construct(private readonly Writer $writer) {}

    /** @return array{headline: string, description: string, byAi: bool} */
    public function draft(Listing $listing): array
    {
        $text = $this->writer->write(self::RULES, $this->facts($listing), 230);

        if ($text !== null) {
            [$headline, $description] = array_pad(preg_split('/\R\s*\R/', $text, 2) ?: [], 2, '');

            if (trim($description) !== '') {
                return ['headline' => Str::limit(trim($headline, " \t\n\r#*\""), 140, ''), 'description' => trim($description), 'byAi' => true];
            }
        }

        return [...$this->plain($listing), 'byAi' => false];
    }

    private function facts(Listing $listing): string
    {
        return implode("\n", array_filter([
            'Kind: '.$listing->kind->label().', '.$listing->category.($listing->is_rental ? ', for rent' : ', for sale'),
            'Suburb: '.trim("{$listing->suburb} {$listing->state}"),
            $listing->beds === null ? null : "Bedrooms: {$listing->beds}", $listing->baths === null ? null : "Bathrooms: {$listing->baths}", $listing->cars === null ? null : "Car spaces: {$listing->cars}",
            $listing->land_m2 === null ? null : 'Land: '.number_format($listing->land_m2).' square metres', $listing->building_m2 === null ? null : 'Building: '.number_format($listing->building_m2).' square metres',
            $listing->features === [] ? null : 'Features: '.implode(', ', $listing->features),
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
