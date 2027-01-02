<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\Rooms;
use App\Modules\Places\Contracts\PostcodeInState;
use Illuminate\Validation\Rule;

/** The checks for what a person types about a listing. */
final class ListingInput
{
    public const STATES = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    /** @return array<string, list<mixed>> a draft may be half finished, so nothing here is required */
    public static function rules(): array
    {
        $number = fn (int $most): array => ['sometimes', 'nullable', 'integer', 'min:0', "max:{$most}"];
        // Nobody sells for nothing. No price is an empty box.
        $money = fn (int $most): array => ['sometimes', 'nullable', 'integer', 'min:1', "max:{$most}"];
        $link = ['sometimes', 'nullable', 'url:http,https', 'max:500'];

        return [
            'kind' => ['sometimes', Rule::enum(Kind::class)], 'is_rental' => ['sometimes', 'boolean'], 'category' => ['sometimes', 'nullable', 'string', 'max:40'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:20', self::UNIT], 'street_number' => ['sometimes', 'nullable', 'string', 'max:30'], 'street' => ['sometimes', 'nullable', 'string', 'max:120'],
            'suburb' => ['sometimes', 'nullable', 'string', 'max:80'], 'state' => ['sometimes', 'nullable', Rule::in(self::STATES)], 'postcode' => ['sometimes', 'nullable', 'digits:4', new PostcodeInState], 'show_address' => ['sometimes', 'boolean'],
            'price' => $money(2_000_000_000), 'price_text' => ['sometimes', 'nullable', 'string', 'max:80', 'not_regex:/^[\\s$\\d.,]+$/'], 'show_price' => ['sometimes', 'boolean'], 'show_costs' => ['sometimes', 'boolean'], 'rent_week' => $money(1_000_000), 'bond' => $number(10_000_000), 'available_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], ...Terms::rules(),
            'beds' => $number(99), 'baths' => $number(99), 'cars' => $number(99), 'land_m2' => $number(100_000_000_000), 'building_m2' => $number(10_000_000),
            'is_new' => ['sometimes', 'nullable', 'boolean'],
            'rooms' => ['sometimes', 'nullable', 'array:'.implode(',', array_keys(Rooms::NAMES))], 'rooms.*' => ['nullable', 'integer', 'min:0', 'max:99'], 'rooms.energy' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'headline' => ['sometimes', 'nullable', 'string', 'max:150'], 'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'features' => ['sometimes', 'array', 'max:130'], 'features.*' => ['string', 'max:60', 'distinct'], 'video_url' => $link, 'tour_url' => $link,
        ];
    }

    /** 2, 3A, G4 or Shop 7. A word alone is no unit. */
    public const UNIT = 'regex:/^(?=.*\d)[\w \-\/.]{1,20}$|^[A-Za-z]{1,2}$/';

    public const WORDS = ['unit.regex' => 'A unit has a number or a letter, such as 2, 3A or G4.', ...Terms::WORDS, 'price.min' => 'The price must be more than zero. You choose below if buyers see it.', 'price_text.not_regex' => 'This box is for words, such as Contact agent. Type the number in the price box.', 'rent_week.min' => 'The rent must be more than zero.', 'rooms.energy.max' => 'An energy rating goes from 0 to 10 stars.'];
}
