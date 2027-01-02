<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Puts the homes in the search, and gives the buyer saved homes and a saved search. */
final class SearchSamples implements AddsSamples, ProvidesSamples
{
    public function __construct(private readonly Alerts $alerts) {}

    public function order(): int
    {
        return 90;
    }

    /** A new version can show more on a card. The night does this too, and testers need not wait for it. */
    public function add(): void
    {
        Artisan::call('search:rebuild');
    }

    public function samples(Cast $cast): void
    {
        Artisan::call('search:rebuild');
        $buyer = $cast->person('buyer');
        $this->alerts->save($buyer, Filters::from(['places' => ['geelong-vic-3220', 'lara-vic-3212'], 'beds' => 3]), 'Homes in Geelong and Lara, 3+ beds', 'daily');
        $folder = Folder::firstOf($buyer);
        $folder->people()->attach($cast->person('buyer2')->id, ['created_at' => now()]);

        foreach (array_slice(array_values(array_filter($cast->homes, fn (array $home): bool => $home['live'] && ! $home['rental'])), 0, 4) as $at => $home) {
            DB::table('saved_homes')->insert(['folder_id' => $folder->id, 'listing_id' => $home['id'], 'user_id' => $buyer->id, 'note' => $at === 0 ? 'Love the garden' : null, 'created_at' => now()]);
        }
    }
}
