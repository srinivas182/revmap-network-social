<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Links of the Socialiser, the agent and the seller, with the people they brought in the last weeks. */
final class SharingSamples implements ProvidesSamples
{
    public function order(): int
    {
        return 62;
    }

    public function samples(Cast $cast): void
    {
        $homes = array_values(array_filter($cast->homes, fn (array $home): bool => $home['live'] && ! $home['rental']));

        foreach (['socialiser' => 9, 'agent' => 5, 'community' => 4, 'seller' => 2] as $key => $count) {
            foreach (array_slice($homes, 0, $count) as $at => $home) {
                $link = DB::table('share_links')->insertGetId(['token' => Str::random(10), 'user_id' => $cast->person($key)->id, 'path' => "/property/{$home['id']}", 'title' => "{$home['number']} {$home['street']}, {$home['suburb']} VIC {$home['postcode']}", 'created_at' => now()->subDays(40 - $at)]);

                foreach (range(1, 4 + ($at * 5 + $count) % 11) as $visitor) {
                    $days = ($visitor * 7 + $at * 3) % 36;
                    $mark = hash('sha256', "sample-{$key}-{$at}-{$visitor}");
                    DB::table('share_visits')->insertOrIgnore(['link_id' => $link, 'visitor' => $mark, 'day' => today()->subDays($days)->toDateString(), 'created_at' => now()->subDays($days)]);

                    foreach ($visitor === 1 ? array_slice(['asked', 'booked', 'came'], 0, 1 + $at % 3) : [] as $step) {
                        DB::table('share_steps')->insertOrIgnore(['listing_id' => $home['id'], 'step' => $step, 'person' => "sample:{$key}-{$at}", 'visitor' => $mark, 'user_id' => null, 'created_at' => now()->subDays(max(0, $days - 1))]);
                    }
                }
            }
        }
    }
}
