<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Search\Contracts\SearchEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Reads every home again each night, for changes that no event tells, such as a new agency name or a visit that has passed. */
final class RebuildSearch extends Command
{
    protected $signature = 'search:rebuild {--early : only the homes in Early Access}';

    protected $description = 'Make the search table again from the listings, without stopping search';

    public function handle(PublicHomes $homes, Indexer $indexer, SearchEngine $engine): int
    {
        $first = array_map(fn (PublicHome $home): int => $home->id, $homes->allEarly(5000));
        array_walk($first, fn (int $id) => rescue(fn () => $indexer->refresh($id)));
        DB::table('search_early')->whereNotIn('listing_id', $first)->delete();

        if ($this->option('early')) {
            return self::SUCCESS;
        }

        $last = $total = 0;

        while (($ids = $homes->after($last, 500)) !== []) {
            // Rows between two public homes belong to homes that are no longer public.
            foreach (DB::table('search_homes')->where('listing_id', '>', $last)->where('listing_id', '<=', end($ids))->whereNotIn('listing_id', $ids)->pluck('listing_id') as $gone) {
                $engine->remove((int) $gone);
            }

            foreach ($ids as $id) {
                rescue(fn () => $indexer->refresh($id));
                $total++;
            }

            $last = end($ids);
        }

        DB::table('search_homes')->where('listing_id', '>', $last)->delete();
        $this->info(number_format($total).' homes are ready to find.');

        return self::SUCCESS;
    }
}
