<?php

declare(strict_types=1);

// Invented homes and people for the walk on a phone in the checks. Never for a real server.
use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;

foreach (['access.app', 'search.site', 'search.plain-words', 'search.alerts', 'site.public', 'leads.on', 'inbox.on', 'inspections.on', 'assistant.ask'] as $one) {
    app(Features::class)->change($one, Audience::Everyone, 'walk');
}
DB::table('place_suburbs')->insert(['slug' => 'lara-vic-3212', 'name' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'lat' => -38.02, 'lng' => 144.41, 'homes' => 900]);
$agent = User::factory()->create(['name' => 'Olivia Owner', 'email' => 'olivia@example.test']);
$agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $agent->id]);
$role = app(People::class)->add($agent, Role::Agency, $agency, 'active');
assert($role instanceof Membership);
$agent->forceFill(['last_role' => (string) $role->id])->save();
$buyer = User::factory()->create(['name' => 'Daniel Price', 'email' => 'daniel@example.test', 'password' => 'a long enough password']);
app(People::class)->join($buyer, Role::Buyer);

foreach (range(1, 40) as $number) {
    $home = app(Listings::class)->save(new Listing(['agency_id' => $agency->id, 'agent_id' => $agent->id]), ['kind' => 'residential', 'category' => $number % 3 === 0 ? 'Unit' : 'House', 'status' => 'active', 'street_number' => (string) $number, 'street' => 'Bay Rd', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 500000 + $number * 10000, 'beds' => 2 + $number % 3, 'baths' => 1 + $number % 2, 'cars' => 1, 'headline' => 'An invented home', 'description' => 'Near the park.', 'published_at' => now()], null);
    app(OpenTimes::class)->put($home->id, null, now()->toImmutable()->addDays(2), now()->toImmutable()->addDays(2)->addMinutes(30));
}
echo 'ready';
