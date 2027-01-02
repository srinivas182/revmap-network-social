<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Samples\StockPhoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A guest, and three owners with twenty stays on the site, one that SRE looks at, and a draft. */
final readonly class StaysSamples implements AddsSamples, ProvidesSamples
{
    /** Inside, one list for each room. A stay takes the next one, so no two homes look the same. */
    private const ROOMS = [
        'Living' => ['1600210492486-724fe5c67fb0', '1502672260266-1c1ef2d93688', '1505691938895-1758d7feb511', '1600607687939-ce8a6c25118c', '1554995207-c18c203602cb', '1493809842364-78817add7ffb', '1560448204-e02f11c3d0e2'],
        'Kitchen' => ['1600585152220-90363fe7e115', '1484154218962-a197022b5858', '1556911220-bff31c812dba', '1507089947368-19c1da9775ae', '1600489000022-c2086d79f9d4'],
        'Dining' => ['1617806118233-18e1de247200'],
        'Bedroom 1' => ['1505693416388-ac5ce068fe85', '1616594039964-ae9021a400a0', '1560185893-a55cbc8c57e8', '1595526114035-0d45ed16cfbf'],
        'Bedroom 2' => ['1540518614846-7eded433c457', '1595526114035-0d45ed16cfbf', '1616594039964-ae9021a400a0'],
        'Bathroom' => ['1584622650111-993a426fbf0a', '1552321554-5fefe8c9ef14', '1560448075-bb485b067938', '1600566752355-35792bedcfea'],
    ];

    /** Owner, status, title, kind, suburb, state, postcode, guests, bedrooms, price of one night, photo outside, what makes it special, and the photo near by. */
    private const HOMES = [
        ['host', 'live', 'Quiet garden home near the surf', 'House', 'Torquay', 'VIC', '3228', 8, 4, 598, '1480074568708-e7b720bb3f09', ['Pool', 'Beach access', 'Fire pit', 'Pets allowed'], '1507525428034-b723cf961d3e'],
        ['host', 'live', 'Loft with a view of the bay', 'Loft', 'Lorne', 'VIC', '3232', 2, 1, 290, '1523217582562-09d0def993a6', ['Ocean view', 'Air conditioning', 'Walk to shops'], '1507525428034-b723cf961d3e'],
        ['host', 'live', 'Forest cabin with a fire', 'Cabin', 'Apollo Bay', 'VIC', '3233', 4, 2, 245, '1449158743715-0a90ebb6d2d8', ['Open fireplace', 'Board games', 'Pets allowed'], null],
        ['host', 'waiting', 'Family house by the beach', 'House', 'Torquay', 'VIC', '3228', 10, 5, 780, '1570129477492-45c003edd2be', ['Beach access', 'Crib', 'Highchair'], null],
        ['host', 'draft', 'Small cabin in the trees', 'Cabin', 'Lorne', 'VIC', '3232', 2, 1, 0, '1542718610-a1d656d1884c', [], null],
        ['host2', 'live', 'White villa with a long pool', 'Villa', 'Noosa Heads', 'QLD', '4567', 10, 5, 1250, '1613490493576-7fde63acd811', ['Pool', 'Air conditioning', 'Beach access', 'Outdoor dining'], '1507525428034-b723cf961d3e'],
        ['host2', 'live', 'Queenslander with palm trees', 'House', 'Port Douglas', 'QLD', '4877', 8, 4, 720, '1564013799919-ab600027ffc6', ['Pool', 'Ceiling fan', 'Garden view'], null],
        ['host2', 'live', 'Rainforest bungalow', 'Bungalow', 'Airlie Beach', 'QLD', '4802', 4, 2, 410, '1520250497591-112f2f40a3f4', ['Pool', 'Mountain view', 'Breakfast'], null],
        ['host2', 'live', 'Beach house on the sand', 'House', 'Hervey Bay', 'QLD', '4655', 6, 3, 520, '1499793983690-e29da59ef1c2', ['Waterfront', 'Kayaks', 'Beach gear'], '1507525428034-b723cf961d3e'],
        ['host2', 'live', 'Ocean view apartment', 'Apartment', 'Surfers Paradise', 'QLD', '4217', 4, 2, 340, '1540541338287-41700207dee6', ['Ocean view', 'Pool', 'Gym', 'Lift'], null],
        ['host2', 'live', 'Modern home for two families', 'House', 'Maroochydore', 'QLD', '4558', 12, 6, 980, '1600596542815-ffad4c1539a9', ['Pool', 'Game console', 'Table tennis', 'Crib'], null],
        ['host2', 'live', 'Lake cabin with a jetty', 'Cabin', 'Strahan', 'TAS', '7468', 4, 2, 315, '1470770841072-f978cf4d019e', ['Lake access', 'Kayaks', 'Open fireplace'], '1439066615861-d1af74d74000'],
        ['host2', 'live', 'Winter lodge with a hot tub', 'House', 'Cradle Mountain', 'TAS', '7306', 8, 4, 690, '1510798831971-661eb04b3739', ['Hot tub', 'Open fireplace', 'Mountain view'], null],
        ['host3', 'live', 'Stone house by the river', 'Farm', 'Hahndorf', 'SA', '5245', 10, 5, 640, '1464146072230-91cabc968266', ['Waterfront', 'Backyard', 'Fire pit'], null],
        ['host3', 'live', 'Little red house on the hill', 'Tiny home', 'Victor Harbor', 'SA', '5211', 2, 1, 185, '1518780664697-55e3ad937233', ['Ocean view', 'Books', 'Self check-in'], null],
        ['host3', 'live', 'Sunset cottage for two', 'Cottage', 'Daylesford', 'VIC', '3460', 2, 1, 260, '1542718610-a1d656d1884c', ['Bathtub', 'Mountain view', 'Breakfast'], null],
        ['host3', 'live', 'Country house with a veranda', 'Guesthouse', 'Mudgee', 'NSW', '2850', 9, 4, 560, '1570129477492-45c003edd2be', ['Backyard', 'Pets allowed', 'Outdoor dining'], null],
        ['host3', 'live', 'Glass house near the beach', 'House', 'Byron Bay', 'NSW', '2481', 6, 3, 890, '1512917774080-9991f1c4c750', ['Pool', 'Beach access', 'EV charger'], '1507525428034-b723cf961d3e'],
        ['host3', 'live', 'Home with pool and city lights', 'House', 'Bondi Beach', 'NSW', '2026', 6, 3, 1100, '1613977257363-707ba9348227', ['Pool', 'Ocean view', 'Walk to shops'], '1507525428034-b723cf961d3e'],
        ['host3', 'live', 'Wine country villa', 'Villa', 'Margaret River', 'WA', '6285', 8, 4, 750, '1580587771525-78b9dba3b914', ['Pool', 'BBQ grill', 'Bikes'], null],
        ['host3', 'live', 'White house near the harbour', 'House', 'Fremantle', 'WA', '6160', 5, 3, 430, '1600585154340-be6161a56a0c', ['Waterfront', 'Walk to shops', 'Step-free entrance'], null],
        ['host3', 'live', 'Pool house under the palms', 'Villa', 'Broome', 'WA', '6725', 6, 3, 610, '1566073771259-6a8506099945', ['Pool', 'Air conditioning', 'Outdoor shower'], null],
    ];

    public function __construct(private Memberships $people, private PictureMaker $pictures, private Features $features, private Spot $spot, private Trips $trips) {}

    public function order(): int
    {
        return 98;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $this->features->isTouched('module.stays') || $this->features->change('module.stays', Audience::Everyone, 'Test site, sprint 108.1');

        $this->features->isTouched('stays.fee') || $this->features->change('stays.fee', Audience::Everyone, 'Test site, sprint 108.5');

        $guest = $this->person('guest', 'Mia Holiday', Role::Guest);
        $owners = ['host' => $this->person('host', 'Emily Stone', Role::Host), 'host2' => $this->person('host2', 'David Lake', Role::Host), 'host3' => $this->person('host3', 'Grace Palmer', Role::Host)];
        Stay::query()->whereIn('user_id', array_column($owners, 'id'))->where('status', 'live')->whereNull('near_lat')->get()->each(fn (Stay $one) => $this->spot->mark($one));
        Stay::query()->whereIn('user_id', array_column($owners, 'id'))->where('status', 'live')->whereDoesntHave('blocks')->get()->each(fn (Stay $one) => $this->close($one));
        $there = Stay::query()->whereIn('user_id', array_column($owners, 'id'))->pluck('title')->all();

        foreach (self::HOMES as $at => $home) {
            in_array($home[2], $there, true) || $this->stay($owners[$home[0]], $at, $home);
        }

        $this->cards($owners['host']);
        $this->fees();
        $this->trips($guest);
        $this->reviews();
        $this->numbers();
        $this->questions($guest);
    }

    /** Emily takes cards, so a test server shows both ways to pay. The other owners are paid at the property. */
    private function cards(User $owner): void
    {
        if (app()->isProduction() || DB::table('stay_accounts')->where(['user_id' => $owner->id, 'is_ready' => true])->exists()) {
            return;
        }

        DB::table('stay_accounts')->where('user_id', $owner->id)->delete();
        DB::table('stay_accounts')->insert(['user_id' => $owner->id, 'stripe_id' => OwnerStripe::SAMPLE.$owner->id, 'is_ready' => true, 'created_at' => now(), 'updated_at' => now()]);
        Stay::query()->where(['user_id' => $owner->id, 'street' => 'Sample Street', 'pays' => 'now'])->whereNull('now_off')->update(['now_off' => 5]);
    }

    /** One home says how far things are, and has a question with an answer. The others say nothing, so a question goes to the owner. */
    private function questions(User $guest): void
    {
        $stay = Stay::query()->where(['title' => 'Quiet garden home near the surf', 'street' => 'Sample Street', 'status' => 'live'])->first();

        if ($stay === null || StayQuestion::query()->where('stay_id', $stay->id)->exists()) {
            return;
        }

        $stay->distances === [] && $stay->update(['distances' => ['Beach' => '5 minutes on foot', 'Shops' => '10 minutes on foot', 'Airport' => '50 minutes by car']]);
        StayQuestion::query()->create(['stay_id' => $stay->id, 'user_id' => $guest->id, 'name' => $guest->name, 'words' => 'Is there a gate, so our dog stays in the garden?', 'answer' => 'Yes. The fence goes all around, and the gate closes by itself.', 'is_open' => true, 'answered_at' => now()]);
    }

    /** People who looked in the last two months, so the numbers of an owner have something to show. */
    private function numbers(): void
    {
        foreach (Stay::query()->where(['street' => 'Sample Street', 'status' => 'live'])->pluck('id') as $at => $id) {
            if (DB::table('stay_days')->where('stay_id', $id)->where('day', '<', Nights::today()->subDays(20)->toDateString())->exists()) {
                continue;
            }

            DB::table('stay_days')->insertOrIgnore(array_map(function (int $ago) use ($id, $at): array {
                $seen = 6 + ($ago * 7 + $at * 5) % 13 + intdiv(59 - $ago, 8);

                return ['stay_id' => $id, 'day' => Nights::today()->subDays($ago)->toDateString(), 'seen' => $seen, 'went' => intdiv($seen, 7)];
            }, range(1, 59)));
        }
    }

    /** One trip that is over, one that is confirmed, and one that waits for the owner. */
    private function trips(User $guest): void
    {
        Stay::query()->whereNull('guide')->where('street', 'Sample Street')->get()->each(fn (Stay $one): bool => $one->update(['guide' => ['way' => 'Turn left after the bakery. The gate is blue.', 'door' => 'The key box is beside the door. The code is 4711.', 'wifi' => 'SampleStay / sunshine', 'tips' => 'Bins go out on Tuesday evening.', 'out' => 'Put the keys back in the box. Take the rubbish out. Close the windows.']]));
        Stay::query()->where('street', 'Sample Street')->whereNull('early_price')->whereHas('user', fn ($user) => $user->where('name', 'Emily Stone'))->update(['early_from' => '12:00', 'early_price' => 40, 'late_until' => '14:00', 'late_price' => 50]);
        // Made before there were words for the last day.
        Stay::query()->where('street', 'Sample Street')->get()->filter(fn (Stay $one): bool => ($one->guide['tips'] ?? null) === 'Bins go out on Tuesday evening.' && blank($one->guide['out'] ?? null))->each(fn (Stay $one): bool => $one->update(['guide' => [...($one->guide ?? []), 'out' => 'Put the keys back in the box. Take the rubbish out. Close the windows.']]));

        if (StayTrip::query()->where('guest_id', $guest->id)->exists()) {
            return;
        }

        foreach ([['Forest cabin with a fire', -6, -3, true], ['Loft with a view of the bay', 9, 12, true], ['Quiet garden home near the surf', 40, 43, false]] as [$title, $in, $out, $isSure]) {
            $stay = Stay::query()->with('user')->where(['title' => $title, 'street' => 'Sample Street', 'status' => 'live'])->first();

            if ($stay === null || $guest->id === 0) {
                continue;
            }

            [$arrive, $leave] = [Nights::today()->addDays($in), Nights::today()->addDays($out)];
            Block::query()->where('stay_id', $stay->id)->whereNull('calendar_id')->where('starts', '<', $leave->toDateString())->where('ends', '>', $arrive->toDateString())->delete();
            $trip = StayTrip::query()->create(['stay_id' => $stay->id, 'guest_id' => $guest->id, 'arrive' => $arrive->toDateString(), 'leave' => $leave->toDateString(), 'guests' => 2, 'total' => Price::whole($stay, 3)['total'] ?? null, 'status' => 'asked', 'terms' => 1]);
            $isSure && $this->trips->confirm($trip);
        }
    }

    /** What earlier guests said, for most of the homes. The made-up guests cannot sign in. */
    private function reviews(): void
    {
        if (Review::query()->exists()) {
            return;
        }

        $friends = User::query()->where('email', 'buyer'.Cast::DOMAIN)->value('id');
        $guests = array_map(function (string $name) use ($friends): User {
            $one = User::query()->firstOrNew(['email' => Str::lower($name).'.stays'.Cast::DOMAIN]);
            $one->exists || $one->forceFill(['name' => "{$name} Sample", 'email_verified_at' => now(), 'introduced_by' => $friends])->save();

            return $one;
        }, ['Sam', 'Priya', 'Lena']);
        $words = [[5, 'Just as in the photos. We slept well and walked to the water before breakfast.'], [4, 'A lovely place for a family. The kitchen has all you need. Bring your own beach towels.'], [5, 'The owner answered at once, and the way in was easy to find.'], [3, 'Nice home. The street is busier than we thought.'], [5, 'We want to come back in winter.']];

        foreach (Stay::query()->where(['status' => 'live', 'street' => 'Sample Street'])->orderBy('id')->get() as $at => $stay) {
            for ($one = 0; $one < $at % 4; $one++) {
                $leave = Nights::today()->subDays(30 + $at * 3 + $one * 40);
                $trip = StayTrip::query()->create(['stay_id' => $stay->id, 'guest_id' => $guests[($at + $one) % 3]->id, 'arrive' => $leave->subDays(3)->toDateString(), 'leave' => $leave->toDateString(), 'guests' => 2, 'status' => 'confirmed', 'terms' => 1, 'decided_at' => now(), 'asked_review_at' => now(), 'shows_friends' => $at % 2 === 0]);
                [$stars, $said] = $words[($at + $one) % 5];
                Review::query()->create(['stay_trip_id' => $trip->id, 'stay_id' => $stay->id, 'side' => 'guest', 'stars' => $stars, 'words' => $said, 'shown_at' => $leave->addDays(4), 'answer' => $stars === 3 ? 'Thank you. We tell guests now about the street, and put in new windows.' : null]);
            }
        }
    }

    /** Every live home has its free weeks. Three are featured, and two are boosted. */
    private function fees(): void
    {
        foreach (Stay::query()->whereIn('status', ['live', 'off'])->whereNotIn('id', Plan::query()->select('stay_id'))->orderBy('id')->get() as $at => $stay) {
            Plan::query()->create(['stay_id' => $stay->id, 'status' => 'free', 'until' => Nights::today()->addDays(12 + $at)]);
            $ends = Nights::today()->addWeeks(4);
            in_array($stay->title, ['Glass house near the beach', 'Forest cabin with a fire'], true) && $stay->update(['boost' => $stay->bedrooms * 10, 'boosted_until' => $ends]);
        }

        // They end by themselves. The next start of the test site puts them on top again.
        Stay::query()->where('status', 'live')->whereIn('title', ['White villa with a long pool', 'Beach house on the sand', 'Pool house under the palms'])->where(fn ($old) => $old->whereNull('featured_until')->orWhere('featured_until', '<=', Nights::today()))->update(['featured_until' => Nights::today()->addWeeks(4)]);
    }

    /** Some nights are taken, each home at other times. */
    private function close(Stay $stay): void
    {
        foreach ([[$stay->id % 9 + 2, 3], [$stay->id % 11 + 16, 4], [$stay->id % 7 + 34, 7], [$stay->id % 13 + 60, 2]] as [$in, $long]) {
            Block::query()->create(['stay_id' => $stay->id, 'starts' => Nights::today()->addDays($in)->toDateString(), 'ends' => Nights::today()->addDays($in + $long)->toDateString()]);
        }
    }

    private function person(string $key, string $name, Role $role): User
    {
        $user = User::query()->where('email', $key.Cast::DOMAIN)->first();

        if ($user === null) {
            $user = new User(['name' => $name, 'email' => $key.Cast::DOMAIN]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->people->join($user, $role);
        }

        return $user;
    }

    /** @param array{string, string, string, string, string, string, string, int, int, int, string, list<string>, string|null} $home */
    private function stay(User $host, int $at, array $home): void
    {
        [, $status, $title, $kind, $suburb, $state, $postcode, $guests, $bedrooms, $price, $front, $special, $near] = $home;
        $stay = Stay::query()->create([
            'user_id' => $host->id, 'slug' => Str::slug("{$title} {$suburb}").'-sample-'.Str::lower(Str::random(4)), 'status' => $status, 'title' => $title, 'kind' => $kind, 'street_number' => (string) ($at + 3), 'street' => 'Sample Street', 'suburb' => $suburb, 'state' => $state, 'postcode' => $postcode,
            'registration' => in_array($state, ['NSW', 'WA'], true) ? 'STRA-SAMPLE-'.str_pad((string) $at, 4, '0', STR_PAD_LEFT) : null,
            'about' => "A made-up stay for testing, in {$suburb}. Room for {$guests} at one table, good beds, and a calm place to sit outside in the evening.", 'guests' => $guests, 'bedrooms' => $bedrooms, 'beds' => max(1, intdiv($guests, 2)), 'baths' => max(1, intdiv($bedrooms, 2)), 'cars' => min(3, $bedrooms),
            'features' => array_values(array_unique(['Wifi', 'Kitchen', 'Coffee maker', 'Heating', 'TV', 'BBQ grill', 'Free parking', 'Smoke alarm', ...$special])), 'prices' => $price === 0 ? [] : [1 => $price, 2 => (int) round($price * 1.92), 3 => (int) round($price * 2.82), 7 => $price * 6],
            'cleaning' => 60 + $bedrooms * 25, 'min_nights' => $at % 3 === 0 ? 2 : 1, 'pays' => ['part', 'now', 'arrival'][$at % 3], 'part' => $at % 3 === 0 ? 30 : null, 'cancel' => ['week', 'flexible', 'fortnight', 'none'][$at % 4],
            'house_rules' => 'No parties. Quiet after 10 pm.', 'right' => 'owner', 'sent_at' => $status === 'draft' ? null : now()->subHours(5), 'live_at' => $status === 'live' ? now()->subDays($at + 1) : null, 'decided_at' => $status === 'live' ? now()->subDays($at + 1) : null,
        ]);

        $photos = ['Outside' => $front, ...($status === 'draft' ? [] : array_replace(array_map(fn (array $ids): string => $ids[$at % count($ids)], self::ROOMS), ['Bedroom 2' => self::ROOMS['Bedroom 2'][($at + 1) % 3]])), ...($near === null ? [] : ['Nearby' => $near])];

        foreach (array_keys($photos) as $position => $room) {
            $photo = StockPhoto::home($photos[$room]);
            $photo === null || $stay->photos()->create([...$this->pictures->make("stays/{$stay->id}", $photo, Photo::SIZES), 'key' => (string) Str::uuid(), 'room' => $room, 'position' => $position]);
        }

        $status === 'live' && $this->spot->mark($stay);
        $status === 'live' && $this->close($stay);
        $terms = Terms::now('owner');
        $status === 'draft' || Agreement::query()->create(['stay_id' => $stay->id, 'user_id' => $host->id, 'name' => $host->name, ...$terms]);
    }
}
