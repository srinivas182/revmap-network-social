<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Models\User;
use App\Modules\Files\Contracts\PictureMaker;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Samples\StockPhoto;
use Illuminate\Support\Facades\DB;

/** Three live adverts with four weeks of numbers, and one that waits for SRE. */
final class AdvertsSamples implements AddsSamples, ProvidesSamples
{
    private const POSTCODES = ['3220', '3212', '3226', '3228', '3224'];

    /** One business for each place on the page of a home. */
    private const BUSINESSES = [
        [1, 'Moving', 'Sample Bay Movers', 'A calm moving day, start to finish', 'We pack, lift and bring it all to your new home.', '1600518464441-9154a4dea21b'],
        [2, 'Solar', 'Sample Sun Solar', 'Lower your power bill from day one', 'Panels and a battery, sized for your roof.', '1509391366360-2e959784a276'],
        [3, 'Plumbing', 'Sample Coast Plumbing', 'Fast, friendly, fixed right', 'Hot water, blocked drains and leaks. Day and night.', '1607472586893-edb57bdc0e39'],
        [5, 'Cleaning', 'Sample Bright Cleaning', 'Hand over the keys with a smile', 'A full clean before you move out, with a list for the agent.', '1484154218962-a197022b5858'],
        [6, 'Furniture', 'Sample Harbour Furniture', 'Make the new place feel like home', 'Sofas, beds and tables, brought and built for you.', '1586023492125-27b2c045efd7'],
        [4, 'Gardening', 'Sample Green Gardens', 'A garden ready for the open day', 'Lawns, hedges and a tidy up before the photos.', '1416879595882-3373a0480b5b'],
    ];

    public function __construct(private readonly PictureMaker $pictures) {}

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

    /** Every sample home shows every place, all but the two strips with a picture. */
    public function add(): void
    {
        $owner = User::query()->where('email', 'advertiser'.Cast::DOMAIN)->first();

        if ($owner === null) {
            return;
        }

        foreach (self::POSTCODES as $postcode) {
            foreach (self::BUSINESSES as [$spot, $category, $business, $title, $words, $photo]) {
                if (Advert::query()->where(['postcode' => $postcode, 'spot' => $spot, 'status' => 'live'])->exists()) {
                    continue;
                }

                $advert = Advert::query()->create(['user_id' => $owner->id, 'spot' => $spot, 'postcode' => $postcode, 'category' => $category, 'business' => $business, 'title' => $title, 'words' => $words, 'phone' => '0400 555 099', 'website' => 'https://business.sample.test', 'months' => 6, 'paid' => 9000, 'status' => 'live', 'starts_on' => today()->subDay(), 'ends_on' => today()->addDays(180)]);
                $picture = Spot::from($spot)->isStrip() ? null : StockPhoto::advert($photo);
                $picture === null || rescue(fn () => $advert->update(['picture' => $this->pictures->make("adverts/{$advert->id}", $picture, AdminAdvertsController::PICTURE)]));
            }
        }
    }
}
