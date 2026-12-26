<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use stdClass;

/** Saved searches. Each home is told once for each search, whatever happens in between. */
final class Alerts
{
    private const IN_ONE_EMAIL = 12;

    public function __construct(private readonly PostgresEngine $engine, private readonly Messenger $messenger) {}

    public function save(User $user, Filters $filters, string $name, string $often): SavedSearch
    {
        return DB::transaction(function () use ($user, $filters, $name, $often): SavedSearch {
            $search = SavedSearch::query()->create(['user_id' => $user->id, 'name' => $name, 'filters' => $filters->toArray(), 'often' => $often, 'market' => $filters->market]);
            DB::statement('update saved_searches set places = array(select jsonb_array_elements_text(?::jsonb)) where id = ?', [json_encode($filters->places, JSON_THROW_ON_ERROR), $search->id]);
            // Homes that are here already were seen on the page, so they are not news.
            DB::table('saved_search_homes')->insertUsing(['search_id', 'listing_id', 'status', 'created_at'], $this->engine->query($filters)->selectRaw("?::bigint, listing_id, 'seen', now()", [$search->id]));

            return $search;
        });
    }

    /** Compares one home with every search it could fit. */
    public function match(int $listingId): void
    {
        $home = DB::table('search_homes')->where('listing_id', $listingId)->first(['market', 'suburb', 'postcode', 'state', 'status']);

        if ($home === null || $home->status === 'under_offer') {
            return;
        }

        SavedSearch::query()->where('market', $home->market)->where('often', '<>', 'never')
            ->whereRaw("(places = '{}' or places && array[?, ?, ?]::text[])", [$home->suburb, $home->postcode, Str::lower($home->state)])
            ->whereNotExists(fn (Builder $told) => $told->from('saved_search_homes')->whereColumn('search_id', 'saved_searches.id')->where('listing_id', $listingId))
            ->chunkById(500, function ($searches) use ($listingId): void {
                $fits = $searches->filter(fn (SavedSearch $one): bool => $this->engine->fits($one->wanted(), $listingId));
                DB::table('saved_search_homes')->insertOrIgnore(array_values($fits->map(fn (SavedSearch $one): array => ['search_id' => $one->id, 'listing_id' => $listingId, 'status' => 'waiting', 'created_at' => now()])->all()));
            });
    }

    /** @return int how many emails went out */
    public function send(string $often): int
    {
        if (! $this->messenger->canEmail()) {
            return 0;
        }

        $sent = 0;
        SavedSearch::query()->with('user')->where('often', $often)->whereExists(fn (Builder $new) => $new->from('saved_search_homes')->whereColumn('search_id', 'saved_searches.id')->where('status', 'waiting'))
            ->chunkById(200, function ($searches) use (&$sent): void {
                foreach ($searches as $search) {
                    $sent += (int) rescue(fn (): bool => $this->tell($search), false);
                }
            });

        return $sent;
    }

    private function tell(SavedSearch $search): bool
    {
        return DB::transaction(function () use ($search): bool {
            // Marked as sent first. Two senders at once can then never tell the same home twice.
            $ids = DB::table('saved_search_homes')->where(['search_id' => $search->id, 'status' => 'waiting'])->lockForUpdate()->pluck('listing_id')->all();
            DB::table('saved_search_homes')->where('search_id', $search->id)->whereIn('listing_id', $ids)->update(['status' => 'sent']);

            // A home may have been sold or changed since it matched.
            $homes = $this->engine->query($search->wanted())->whereIn('listing_id', $ids)->orderByDesc('since')->get(['listing_id', 'card']);

            if ($homes->isEmpty() || $search->user->suspended_at !== null) {
                return false;
            }

            $items = $homes->take(self::IN_ONE_EMAIL)->map(function (stdClass $one): array {
                $card = json_decode($one->card, true, flags: JSON_THROW_ON_ERROR);
                $facts = array_filter([$card['price'], $card['beds'] === null ? null : "{$card['beds']} beds", $card['baths'] === null ? null : "{$card['baths']} baths", $card['cars'] === null ? null : "{$card['cars']} cars"]);

                return ['title' => $card['address'], 'text' => implode(', ', $facts), 'link' => url("/property/{$one->listing_id}"), 'photo' => isset($card['photos'][0]) ? url($card['photos'][0]) : null];
            });
            $count = $homes->count();
            $what = $count === 1 ? 'A new home' : "{$count} new homes";

            $this->messenger->email($search->user->email, new Letter(
                "{$what} for you: {$search->name}", "{$what} for you", $search->user->firstName(), ["For your search: {$search->name}."], button: 'See them all', link: url('/search?'.http_build_query($search->filters)),
                items: array_values($items->all()), stop: URL::signedRoute('searches.stop', ['id' => $search->id]),
                key: 'search.new',
            ));
            $search->update(['sent_at' => now()]);

            return true;
        });
    }
}
