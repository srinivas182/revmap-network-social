<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;

/** Three live adverts with four weeks of numbers, and one that waits for SRE. */
final class AdvertsSamples implements ProvidesSamples
{
    public function order(): int
    {
        return 55;
    }

    public function samples(Cast $cast): void
    {
        $shared = ['user_id' => $cast->person('advertiser')->id, 'category' => 'Moving', 'business' => 'Sample Bay Movers', 'words' => 'We pack, lift and bring it all to your new home.', 'website' => 'https://movers.sample.test', 'months' => 1, 'paid' => 9000];

        foreach ([[1, '3220', 'A calm moving day, start to finish'], [2, '3212', 'Moving boxes at your door tomorrow'], [3, '3228', 'From Geelong to the coast in one day']] as $at => [$spot, $postcode, $title]) {
            $advert = Advert::query()->create([...$shared, 'spot' => $spot, 'postcode' => $postcode, 'title' => $title, 'status' => 'live', 'starts_on' => today()->subDays(28), 'ends_on' => today()->addDays(30 + $at)]);
            $cast->adverts[] = $advert->id;

            foreach (range(0, 27) as $day) {
                $views = 60 + ($day * 17 + $at * 29) % 70;
                DB::table('advert_days')->insert(['advert_id' => $advert->id, 'day' => today()->subDays($day)->toDateString(), 'views' => $views, 'clicks' => intdiv($views, 16), 'visits' => intdiv($views, 40)]);
            }
        }

        Advert::query()->create([...$shared, 'spot' => 4, 'postcode' => '3224', 'title' => 'Now also on Sundays', 'status' => 'waiting', 'starts_on' => today()->addDays(3), 'ends_on' => today()->addDays(32)]);
    }
}
