<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Sellers\Contracts\OwnerCards;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Samples\StockPhoto;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The home of the sample seller and of the sample buyer, half filled in, so every part of the page has something to show. */
final readonly class RecordsSamples implements AddsSamples, ProvidesSamples
{
    /** Kind, name, photo, long, wide, ceiling, floor, walls, bench, heating */
    private const ROOMS = [
        ['Kitchen', null, '1600585152220-90363fe7e115', 5.4, 4.2, 2.7, 'Engineered timber', 'Painted plaster', 'Engineered stone', 'Ducted heating'],
        ['Living', null, '1600210492486-724fe5c67fb0', 6.1, 4.8, 2.7, 'Carpet', 'Painted plaster', null, 'Split system'],
        ['Dining', null, '1617806118233-18e1de247200', 4.0, 3.6, 2.7, 'Engineered timber', 'Painted plaster', null, 'Ducted heating'],
        ['Primary bedroom', null, '1540518614846-7eded433c457', 4.6, 4.1, 2.7, 'Carpet', 'Painted plaster', null, 'Ceiling fan'],
        ['Bedroom', 'Bedroom 2', '1505693416388-ac5ce068fe85', 3.6, 3.4, 2.7, 'Carpet', null, null, null],
        ['Bathroom', null, '1584622650111-993a426fbf0a', 3.2, 2.1, 2.4, 'Matte tile', 'Full height tile', 'Natural stone', 'Underfloor heating'],
        ['Laundry', null, '1626806787461-102c1bfaaea1', null, null, null, null, null, null, null],
        ['Garage', null, null, 6.0, 5.8, null, 'Polished concrete', null, null, null],
    ];

    public function __construct(private OwnerCards $cards, private PictureMaker $pictures, private Features $features) {}

    public function order(): int
    {
        return 97;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $this->features->isTouched('module.records') || $this->features->change('module.records', Audience::Everyone, 'Test site, sprint 107.3');

        foreach (['seller' => '22', 'buyer' => '9'] as $name => $number) {
            $user = User::query()->where('email', $name.Cast::DOMAIN)->first();

            if ($user !== null && ! Record::query()->where('user_id', $user->id)->exists()) {
                $this->home($user, $number);
            }
        }
    }

    private function home(User $user, string $number): void
    {
        $card = $this->cards->add($user, ['kind' => 'residential', 'category' => 'House', 'street_number' => $number, 'street' => 'Example Avenue', 'suburb' => 'Highton', 'state' => 'VIC', 'postcode' => '3216', 'beds' => 4, 'baths' => 2, 'cars' => 2, 'land_m2' => 640]);
        $record = Record::query()->create(['card_id' => $card, 'user_id' => $user->id, 'plan' => 'keep', 'house_m2' => 212, 'garden' => 'Lawn in front, natives at the back, drip watering', 'hot_water' => 'Solar with gas boost', 'hot_water_count' => 1, 'solar' => '6.6 kW, 20 panels', 'features' => ['Solar panels', 'Kitchen island', 'Dishwasher', 'Deck', 'Ducted heating', 'Low maintenance garden']]);
        $this->photo($record, null, '1480074568708-e7b720bb3f09');

        foreach (self::ROOMS as $at => [$kind, $name, $photo, $long, $wide, $high, $floor, $walls, $bench, $heating]) {
            $room = $record->rooms()->create(['kind' => $kind, 'name' => $name, 'position' => $at, 'long_m' => $long, 'wide_m' => $wide, 'ceiling_m' => $high, 'floor' => $floor, 'walls' => $walls, 'bench' => $bench, 'heating' => $heating]);
            $shot = $photo === null ? null : $this->photo($record, $room, $photo);

            if ($kind === 'Kitchen') {
                // Invented brands and numbers.
                $record->things()->create(['room_id' => $room->id, 'name' => 'Oven', 'brand' => 'Sample Brand', 'model' => 'SB-60 Oven', 'power' => 'Electric', 'serial' => 'SAMPLE-0001', 'paid' => '1890', 'bought_on' => '2024-03-01', 'warranty_until' => '2027-03-01', 'photo_id' => $shot?->id, 'spot_x' => 20, 'spot_y' => 44]);
                $record->things()->create(['room_id' => $room->id, 'name' => 'Cooktop', 'brand' => 'Sample Brand', 'model' => 'SB-90 Top', 'power' => 'Induction', 'paid' => '1450', 'bought_on' => '2024-03-01', 'photo_id' => $shot?->id, 'spot_x' => 45, 'spot_y' => 50]);
                $record->things()->create(['room_id' => $room->id, 'name' => 'Bar stools', 'paid' => '640', 'stays' => false, 'photo_id' => $shot?->id, 'spot_x' => 58, 'spot_y' => 80]);
            } elseif ($kind === 'Laundry') {
                $record->things()->create(['room_id' => $room->id, 'name' => 'Washing machine', 'brand' => 'Sample Brand', 'model' => 'SB-8 Wash', 'power' => 'Electric', 'paid' => '990', 'stays' => false, 'photo_id' => $shot?->id, 'spot_x' => 46, 'spot_y' => 62]);
            }
        }
    }

    private function photo(Record $record, ?Room $room, string $id): ?Photo
    {
        $bytes = StockPhoto::home($id);

        if ($bytes === null) {
            return null;
        }

        $paths = [];

        foreach ([1600, 640] as $width) {
            Storage::disk('local')->put($paths[] = $record->folder().'/'.Str::random(40), Crypt::encryptString($this->pictures->clean($bytes, $width)));
        }

        return $record->photos()->create(['room_id' => $room?->id, 'key' => (string) Str::uuid(), 'kind' => 'photo', 'mime' => 'image/webp', 'path' => $paths[0], 'small' => $paths[1]]);
    }
}
