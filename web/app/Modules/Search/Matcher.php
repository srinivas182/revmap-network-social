<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use App\Modules\Search\Contracts\HomeMatcher;
use Carbon\CarbonImmutable;

final readonly class Matcher implements HomeMatcher
{
    public function __construct(private PostgresEngine $engine, private PlaceFinder $places) {}

    public function clean(array $wish): array
    {
        return Filters::from($wish)->toArray();
    }

    public function words(array $wish): string
    {
        $filters = Filters::from($wish);

        return $filters->name(array_values(array_map(fn (Suburb $one): string => $one->name, $this->places->named($filters->places))));
    }

    public function find(array $wish, int $page = 1): array
    {
        $filters = Filters::from([...$wish, 'page' => $page]);

        return ['total' => $this->engine->count($filters), 'homes' => $this->engine->find($filters)];
    }

    public function fits(array $wish, int $listingId): bool
    {
        return $this->engine->fits(Filters::from($wish), $listingId);
    }

    public function newer(array $wish, CarbonImmutable $at): array
    {
        return array_values(array_map(intval(...), $this->engine->query(Filters::from($wish))->where('since', '>', $at)->orderByDesc('since')->limit(100)->pluck('listing_id')->all()));
    }
}
