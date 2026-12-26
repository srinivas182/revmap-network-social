<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Models\User;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The contacts of a made-up agency, as if they came from its CRM. Their addresses lead nowhere. */
final readonly class ContactsSamples implements AddsSamples, ProvidesSamples
{
    private const FIRST = ['Ava', 'Ben', 'Clara', 'Dev', 'Ella', 'Finn', 'Grace', 'Harry', 'Isla', 'Jonas', 'Kira', 'Leo', 'Maya', 'Nico', 'Olive', 'Pete', 'Quinn', 'Rosa', 'Sam', 'Tara'];

    private const LAST = ['Thompson', 'Carter', 'Jones', 'Patel', 'Nguyen', 'Walsh', 'Kim', 'Lowe', 'Brown'];

    private const SUBURBS = [['Geelong', '3220'], ['Lara', '3212'], ['Torquay', '3228'], ['Ocean Grove', '3226'], ['Leopold', '3224']];

    public function __construct(private AgencyDirectory $directory, private AgencyListings $homes) {}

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
        $this->people();
        $this->leases();
    }

    /** Renters and landlords of the made-up property manager. */
    private function leases(): void
    {
        $manager = User::query()->where('email', 'manager'.Cast::DOMAIN)->first();
        $agency = $manager === null ? null : ($this->directory->of($manager->id)[0] ?? null);

        if ($manager === null || $agency === null || Contact::query()->where('agent_id', $manager->id)->whereNotNull('lease_until')->exists()) {
            return;
        }

        for ($at = 0; $at < 36; $at++) {
            $from = today()->subDays([1, 30, 275, 190, 365, 80][$at % 6] + intdiv($at, 6));
            $isLandlord = $at % 3 === 2;
            $name = self::FIRST[($at * 3 + 1) % 20].' '.self::LAST[($at * 2) % 9];
            Contact::query()->create(['agency_id' => $agency, 'agent_id' => $manager->id, 'external_id' => 'L-'.(500 + $at), 'name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).".l{$at}@example.test", 'phone' => $phone = sprintf('0491 571 %03d', 500 + $at), 'phone_key' => Contact::key($phone), 'suburb' => self::SUBURBS[$at % 5][0], 'state' => 'VIC', 'postcode' => self::SUBURBS[$at % 5][1],
                'tags' => [$isLandlord ? 'Landlord' : 'Renter'], 'birthday' => $at % 2 === 0 ? today()->addDays($at * 7 % 365)->format('md') : null, 'lease_from' => $from->toDateString(), 'lease_until' => $from->addYear()->toDateString(), 'last_on' => today()->subDays($at * 6)->toDateString(), 'agree' => 'client', 'source' => 'crm']);
        }
    }

    private function people(): void
    {
        $owner = User::query()->where('email', 'agency'.Cast::DOMAIN)->first();
        $agency = $owner === null ? null : ($this->directory->of($owner->id)[0] ?? null);

        if ($agency === null || Contact::query()->where('agency_id', $agency)->exists()) {
            return;
        }

        $team = array_keys($this->directory->team($agency));
        $agent = User::query()->where('email', 'agent'.Cast::DOMAIN)->value('id');
        $notes = ['Has a loan until March.', 'Asked for a price guide.', 'Likes a big garden.', 'Two children, wants a school close by.', 'Call after five.'];
        $homes = array_column($this->homes->records($agency, 'added', CarbonImmutable::now()->subMonths(3), CarbonImmutable::now()), 'id');
        $rows = [];

        for ($at = 0; $at < 120; $at++) {
            [$suburb, $postcode] = self::SUBURBS[$at % 5];
            $first = self::FIRST[$at % 20];
            $last = self::LAST[intdiv($at, 7) % 9];
            $bought = $at % 3 === 0 ? today()->subYears($at % 4 + 1)->addDays($at * 3 % 60 - 8) : ($at % 11 === 1 ? today()->subDays(1 + $at % 40) : null);
            $sold = $at % 5 === 3 ? today()->subDays(20 + $at * 9) : null;
            $isBuyer = $at % 4 === 1;
            $selling = $at % 12 === 11 ? ($homes[intdiv($at, 12)] ?? null) : null;
            // Numbers and addresses that belong to nobody.
            $phone = sprintf('0491 57%d %03d', $at % 2, 200 + $at);
            $rows[] = [
                'agency_id' => $agency, 'agent_id' => $at % 2 === 0 && $agent !== null ? $agent : ($team[$at % max(1, count($team))] ?? null), 'external_id' => 'S-'.(1000 + $at), 'name' => "{$first} {$last}", 'email' => $at % 13 === 12 ? null : strtolower("{$first}.{$last}.{$at}").'@example.test', 'phone' => $phone, 'phone_key' => Contact::key($phone),
                'suburb' => $suburb, 'state' => 'VIC', 'postcode' => $postcode, 'tags' => json_encode(Book::tags([...($isBuyer ? ['Buyer'] : []), ...($selling !== null ? ['Seller'] : []), ...($at % 9 === 4 ? ['Landlord'] : []), ...($at % 17 === 5 ? ['Investor'] : []), ...($at % 10 === 7 ? ['Owner'] : [])], array_filter(['bought_on' => $bought, 'sold_on' => $sold]))),
                'birthday' => $at % 2 === 0 ? today()->addDays($at * 5 % 365)->format('md') : null, 'bought_on' => $bought?->toDateString(), 'sold_on' => $sold?->toDateString(), 'appraised_on' => $at % 10 === 7 ? today()->subDays([1, 7, 30, 12][$at % 4])->toDateString() : null, 'last_on' => today()->subDays($at * 4 % 300)->toDateString(),
                'wish' => $isBuyer ? json_encode(['suburbs' => [$suburb], 'most' => 700000 + $at * 5000, 'beds' => 2 + $at % 3]) : null, 'listing_id' => $selling, 'agree' => $at % 8 === 6 ? 'ask' : ($at % 19 === 18 ? 'no' : ($bought !== null || $sold !== null ? 'client' : 'yes')), 'source' => 'crm', 'created_at' => now()->subDays($at % 50), 'updated_at' => now(),
            ];
        }

        DB::table('contacts')->insert($rows);

        foreach (Contact::query()->where('agency_id', $agency)->orderBy('id')->limit(25)->get() as $at => $one) {
            DB::table('contact_notes')->insert(['contact_id' => $one->id, 'user_id' => $agent, 'words' => $notes[$at % 5], 'created_at' => now()->subDays($at)]);
        }
    }
}
