<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Search\Contracts\SearchEngine;
use App\Platform\Speed\Measure;
use App\Platform\Speed\ProvidesSpeed;
use Illuminate\Support\Facades\DB;

/** Times the searches people really make, on invented homes. */
final readonly class SearchSpeed implements ProvidesSpeed
{
    private const TARGET = 300;

    public function __construct(private SearchEngine $engine) {}

    public function measure(): array
    {
        $town = (string) DB::table('place_suburbs')->orderBy('id')->skip(500)->value('slug');
        $searches = [
            'Newest homes for sale' => [],
            'Homes in one suburb' => ['places' => [$town]],
            'State, price and bedrooms' => ['places' => ['vic'], 'min' => 600_000, 'max' => 900_000, 'beds' => 3],
            'Every filter at once' => ['places' => ['vic'], 'min' => 500_000, 'max' => 1_200_000, 'beds' => 3, 'baths' => 2, 'cars' => 1, 'not' => ['Unit', 'Apartment'], 'features' => ['Pool', 'Shed', 'Study'], 'land' => 600],
            'Lowest price first' => ['sort' => 'low', 'max' => 900_000],
            'A word in the text' => ['words' => ['beach']],
            'A rare word' => ['words' => ['code2711']],
            'Open for inspection this week' => ['visits' => 1, 'sort' => 'visit'],
            'A search with no result' => ['types' => ['Villa'], 'max' => 1000],
            'Inside a drawn area' => ['area' => '144,-38~145,-38~145,-37~144,-37'],
            'Sold homes' => ['market' => 'sold', 'places' => ['nsw'], 'beds' => 4],
            'Page 10' => ['places' => ['vic'], 'page' => 10],
        ];
        $all = [];

        foreach ($searches as $name => $input) {
            $filters = Filters::from($input);
            $all[] = Measure::time($name, self::TARGET, fn (): array => $this->engine->page($filters));
        }

        // The map of a state is kept for five minutes. Another small lowest price each time makes it new, which is the slowest case.
        $new = random_int(1, 90_000);

        foreach (['Map of a state' => [141, -39, 149, -34], 'Map of a city' => [144.5, -38.2, 145.4, -37.5], 'Map of a few streets' => [144.9, -37.9, 144.96, -37.85]] as $name => $box) {
            $all[] = Measure::time($name, self::TARGET, function () use ($box, &$new): void {
                $this->engine->pins(Filters::from(['min' => 1 + $new++]), $box);
            });
        }

        $all[] = Measure::time('Map of a state, sold homes', 2000, function () use (&$new): void {
            $this->engine->pins(Filters::from(['market' => 'sold', 'min' => 1 + $new++]), [141, -39, 149, -34]);
        }, note: 'Made once in five minutes. Everyone else gets the kept one at once.');

        return $all;
    }
}
