<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** What buyers look at and how they find it, by suburb. Only totals: no person, no address and no single home. */
final class AdminRatedController
{
    /** People in a suburb before it shows. */
    private const PEOPLE = 10;

    public function index(): Response
    {
        $since = now()->subYear();
        $rows = DB::table('home_checks')->leftJoin('listings', 'listings.id', '=', 'home_checks.listing_id')->leftJoin('seen_homes', 'seen_homes.id', '=', 'home_checks.seen_id')->where('home_checks.updated_at', '>', $since)->where('items', '<>', '{}')->orderByDesc('home_checks.id')->limit(20000)
            ->get(['home_checks.user_id', 'items', 'home_checks.listing_id', 'seen_id', DB::raw("coalesce(listings.suburb, seen_homes.suburb) || ' ' || coalesce(listings.state, seen_homes.state) as place")]);
        $suburbs = $rows->whereNotNull('place')->groupBy('place')->filter(fn (Collection $some): bool => $some->pluck('user_id')->unique()->count() >= self::PEOPLE)->map(function (Collection $some, string $place): array {
            $checks = $some->map(fn (stdClass $one): HomeCheck => new HomeCheck(['items' => json_decode((string) $one->items, true)]));
            $middle = fn (callable $of): ?float => ($all = $checks->map($of)->filter(fn (?float $score): bool => $score !== null))->isEmpty() ? null : round((float) $all->avg(), 1);

            return ['place' => $place, 'people' => $some->pluck('user_id')->unique()->count(), 'homes' => $some->pluck('listing_id')->filter()->unique()->count() + $some->pluck('seen_id')->filter()->unique()->count(), 'score' => $middle(fn (HomeCheck $one): ?float => $one->score()), 'parts' => array_map(fn (string $part): ?float => $middle(fn (HomeCheck $one): ?float => $one->parts()[$part]), array_keys(Items::PARTS))];
        })->sortByDesc('people')->take(200)->values();
        // Where people look at homes that SRE does not have: a place to win an agent.
        $wanted = DB::table('seen_homes')->whereNull('listing_id')->where('created_at', '>', $since)->selectRaw("suburb || ' ' || state as place, count(distinct user_id) as people, count(distinct plain) as homes")->groupBy('suburb', 'state')->havingRaw('count(distinct user_id) >= ?', [self::PEOPLE])->orderByDesc('people')->limit(50)->get();

        return Inertia::render('tools/rated', [
            'numbers' => ['people' => $rows->pluck('user_id')->unique()->count(), 'looks' => $rows->count(), 'here' => $rows->whereNotNull('listing_id')->count(), 'away' => $rows->whereNotNull('seen_id')->count()],
            'titles' => array_column(Items::PARTS, 'title'), 'suburbs' => $suburbs, 'wanted' => $wanted, 'least' => self::PEOPLE,
        ]);
    }
}
