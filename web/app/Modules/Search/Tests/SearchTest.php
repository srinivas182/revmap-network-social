<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Integrations\Integration;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Messages\LetterMail;
use App\Modules\Search\Alerts;
use App\Modules\Search\Contracts\SearchEngine;
use App\Modules\Search\Filters;
use App\Modules\Search\Folder;
use App\Modules\Search\PlainWords;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Mail::fake();
    foreach (['site', 'map', 'plain-words', 'alerts'] as $one) {
        app(Features::class)->change("search.{$one}", Audience::Everyone, 'test');
    }
    $suburb = fn (string $name, string $state, string $postcode, float $lat, float $lng, int $homes): array => ['slug' => Str::slug("{$name} {$state} {$postcode}"), 'name' => $name, 'state' => $state, 'postcode' => $postcode, 'lat' => $lat, 'lng' => $lng, 'homes' => $homes];
    DB::table('place_suburbs')->insert([$suburb('Geelong', 'VIC', '3220', -38.15, 144.36, 900), $suburb('Lara', 'VIC', '3212', -38.02, 144.41, 500), $suburb('Ocean Grove', 'VIC', '3226', -38.26, 144.52, 700), $suburb('Richmond', 'VIC', '3121', -37.82, 145.0, 800), $suburb('Richmond', 'NSW', '2753', -33.6, 150.75, 300), $suburb('The Gap', 'QLD', '4061', -27.44, 152.95, 400)]);
    foreach (range(1, 9) as $n) {
        DB::table('place_addresses')->insert(['pid' => "P{$n}", 'number' => (string) $n, 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'typed' => "{$n} bay road geelong 3220", 'lat' => -38.15 + $n / 1000, 'lng' => 144.36 + $n / 1000]);
    }
    $this->home = fn (array $with = []): Listing => app(Listings::class)->save(new Listing, [...['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 700000, 'beds' => 3, 'baths' => 1, 'cars' => 1, 'headline' => 'A home', 'description' => 'Close to the beaches.', 'published_at' => now()], ...$with], null);
    $this->find = fn (array $filters): array => array_column(app(SearchEngine::class)->find(Filters::from($filters)), 'id');
});

it('shows a home the moment it is live, and hides it the moment it is not', function (): void {
    $home = ($this->home)(['status' => 'draft']);
    expect(($this->find)([]))->toBe([]);
    app(Listings::class)->save($home, ['status' => 'active'], null);
    expect(($this->find)([]))->toBe([$home->id]);
    app(Listings::class)->save($home, ['status' => 'withdrawn'], null);
    expect(($this->find)([]))->toBe([]);
});

it('never shows a hidden address or a hidden sold price', function (): void {
    $hidden = ($this->home)(['show_address' => false]);
    ($this->home)(['status' => 'sold', 'sold_price' => 812345, 'show_sold_price' => false, 'show_address' => false]);
    $all = json_encode(DB::table('search_homes')->get());
    expect($all)->not->toContain('Bay')->not->toContain('812')->and(DB::table('search_homes')->where('listing_id', $hidden->id)->value('exact'))->toBeFalse();
    $this->get('/search?market=sold&min=800000')->assertInertia(fn ($page) => $page->has('homes', 0)->where('unpriced', 1));
});

it('never breaks a chosen filter, whatever is chosen', function (): void {
    mt_srand(4);
    $pick = fn (array $from): mixed => $from[mt_rand(0, count($from) - 1)];
    foreach (range(1, 150) as $n) {
        $place = $pick([['Geelong', '3220'], ['Lara', '3212'], ['Ocean Grove', '3226']]);
        ($this->home)(['category' => $pick(['House', 'Unit', 'Apartment', 'Townhouse']), 'suburb' => $place[0], 'postcode' => $place[1], 'price' => $pick([null, 450000, 600000, 750000, 900000, 1200000]), 'beds' => $pick([null, 1, 2, 3, 4, 5]), 'baths' => $pick([1, 2, 3]), 'cars' => $pick([null, 0, 1, 2]), 'land_m2' => $pick([null, 300, 700, 5000]), 'features' => $pick([[], ['Pool'], ['Pool', 'Shed'], ['Study']])]);
    }
    $homes = Listing::query()->get()->keyBy('id');

    foreach (range(1, 120) as $n) {
        $filters = array_filter(['places' => $pick([[], ['lara-vic-3212'], ['3226', 'geelong-vic-3220'], ['vic']]), 'types' => $pick([[], [], ['House'], ['Unit', 'Townhouse']]), 'not' => $pick([[], ['Apartment'], ['House', 'Unit']]), 'min' => $pick([null, 500000]), 'max' => $pick([null, 800000]), 'beds' => $pick([null, 2, 4]), 'baths' => $pick([null, 2]), 'cars' => $pick([null, 1]), 'land' => $pick([null, 600]), 'features' => $pick([[], ['Pool'], ['Pool', 'Shed']])]);
        $read = Filters::from($filters);
        $right = $homes->filter(fn (Listing $one): bool => ($read->places === [] || in_array('vic', $read->places, true) || in_array(Str::slug("{$one->suburb} vic {$one->postcode}"), $read->places, true) || in_array($one->postcode, $read->places, true))
            && ($read->types === [] || in_array($one->category, $read->types, true)) && ! in_array($one->category, $read->not, true)
            && ($read->min === null || $one->price !== null && $one->price >= $read->min) && ($read->max === null || $one->price !== null && $one->price <= $read->max)
            && ($read->beds === null || $one->beds >= $read->beds) && ($read->baths === null || $one->baths >= $read->baths) && ($read->cars === null || $one->cars >= $read->cars) && ($read->land === null || $one->land_m2 >= $read->land)
            && array_diff($read->features, $one->features) === []);
        $found = [];
        for ($page = 1; ($some = ($this->find)([...$filters, 'page' => $page])) !== []; $page++) {
            $found = [...$found, ...$some];
        }
        expect(collect($found)->sort()->values()->all())->toBe($right->keys()->sort()->values()->all())->and(app(SearchEngine::class)->count($read))->toBe($right->count());
    }
});

it('puts homes without a price in their own group', function (): void {
    ($this->home)(['price' => 650000]);
    $none = ($this->home)(['price' => null, 'price_text' => 'Contact agent']);
    $this->get('/search?max=800000')->assertInertia(fn ($page) => $page->where('total', 1)->where('unpriced', 1));
    expect(($this->find)(['max' => 800000, 'unpriced' => true]))->toBe([$none->id]);
});

it('finds homes inside a drawn area, and only those with an exact place', function (): void {
    $in = ($this->home)(['street_number' => '2']);
    ($this->home)(['street_number' => '9']);
    ($this->home)(['street_number' => '77']);
    $area = '144.3605,-38.1495~144.3635,-38.1495~144.3635,-38.1465~144.3605,-38.1465';
    expect(($this->find)(['area' => $area]))->toBe([$in->id])->and(($this->find)([]))->toHaveCount(3);
    expect(Filters::from(['area' => "1,2~3,4~5,6'); drop table users"])->area)->toBe([]);
});

it('gives a map few markers, whatever the number of homes', function (): void {
    foreach (range(1, 9) as $n) {
        ($this->home)(['street_number' => (string) $n]);
    }
    $far = $this->getJson('/search/pins?box=140,-40,150,-35')->assertOk()->json();
    expect($far)->toHaveCount(1)->and($far[0]['count'])->toBe(9);
    $near = $this->getJson('/search/pins?box=144.36,-38.15,144.37,-38.14')->json();
    expect(array_sum(array_column($near, 'count')))->toBe(9)->and(count($near))->toBeGreaterThan(3);
    $this->getJson('/search/pins?box=5,5,1,1')->assertUnprocessable();
    $this->getJson('/search/near?box=144.36,-38.15,144.37,-38.14')->assertJsonCount(9);
});

it('reads plain words', function (string $words, array $right, array $left = []): void {
    $read = app(PlainWords::class)->read($words);
    expect($read['filters']->toArray())->toEqual(Filters::from($right)->toArray())->and($read['left'])->toBe($left);
})->with([
    ['3 bed near the beach under $900k with a shed', ['beds' => 3, 'max' => 900000, 'features' => ['Shed'], 'words' => ['beach']]],
    ['Three bedroom house in Ocean Grove', ['beds' => 3, 'types' => ['House'], 'places' => ['ocean-grove-vic-3226']]],
    ['4+ beds 2 baths double garage Lara', ['beds' => 4, 'baths' => 2, 'cars' => 2, 'places' => ['lara-vic-3212']]],
    ['unit to rent in richmond under $550 a week', ['market' => 'rent', 'types' => ['Unit'], 'places' => ['richmond-vic-3121'], 'max' => 550]],
    ['richmond nsw house', ['types' => ['House'], 'places' => ['richmond-nsw-2753']]],
    ['$700k to $900k geelong', ['min' => 700000, 'max' => 900000, 'places' => ['geelong-vic-3220']]],
    ['between 700 and 900k in 3220', ['min' => 700000, 'max' => 900000, 'places' => ['3220']]],
    ['over 1.2m with a pool', ['min' => 1200000, 'features' => ['Pool']]],
    ['under 1 million', ['max' => 1000000]],
    ['townhouse, not a unit', ['types' => ['Townhouse'], 'not' => ['Unit']]],
    ['3 bedroom no apartments or units geelong', ['beds' => 3, 'not' => ['Unit', 'Apartment'], 'places' => ['geelong-vic-3220']]],
    ['5 acres with a shed', ['land' => 20234, 'features' => ['Shed']]],
    ['land over 600sqm in lara', ['land' => 600, 'types' => ['Residential land'], 'places' => ['lara-vic-3212']]],
    ['pet friendly rental lara 2 br', ['market' => 'rent', 'beds' => 2, 'features' => ['Pets allowed'], 'places' => ['lara-vic-3212']]],
    ['sold houses in the gap', ['market' => 'sold', 'types' => ['House'], 'places' => ['the-gap-qld-4061']]],
    ['homes in vic with solar and a study', ['places' => ['vic'], 'features' => ['Solar panels', 'Study']]],
    ['open this saturday in geelong', ['visits' => true, 'places' => ['geelong-vic-3220']]],
    ['quiet house near a park and school', ['types' => ['House'], 'words' => ['park', 'school', 'quiet']]],
    ['$650pw 3 bed', ['market' => 'rent', 'beds' => 3, 'max' => 650]],
    ['farm near lara', ['kinds' => ['rural'], 'places' => ['lara-vic-3212']]],
    ['house with a turret in lara', ['types' => ['House'], 'places' => ['lara-vic-3212']], ['turret']],
    ['', []],
]);

it('lets AI add only what the rules allow, and says so', function (): void {
    app(Features::class)->change('search.ai', Audience::Everyone, 'test');
    $this->mock(AiDesk::class)->shouldReceive('free')->once()->andReturn('{"features":["Fireplace","Helipad"],"words":["cosy"],"max":1,"places":["lara-vic-3212"]}');
    $this->post('/search/words', ['words' => 'somewhere toasty for winter'])->assertRedirect('/search?'.http_build_query(['market' => 'buy', 'features' => ['Fireplace'], 'words' => ['cosy']]))->assertSessionHas('heard.ai', true);
    // The same words again cost nothing.
    $this->post('/search/words', ['words' => 'Somewhere toasty for winter']);
});

it('emails each new home once', function (): void {
    ($this->home)();
    $user = User::factory()->create();
    $this->actingAs($user)->post('/saved/searches', ['name' => 'Lara homes', 'often' => 'instant', 'filters' => ['max' => 800000]])->assertSessionHasNoErrors();
    $send = fn () => $this->artisan('search:alerts', ['often' => 'instant']);
    $send();
    Mail::assertNothingOutgoing();

    $new = ($this->home)(['suburb' => 'Lara', 'postcode' => '3212']);
    ($this->home)(['price' => 950000]);
    $send();
    $send();
    app(Listings::class)->save($new, ['headline' => 'New words'], null);
    $send();
    Mail::assertQueued(LetterMail::class, 1);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => count($mail->letter->items) === 1 && $mail->letter->stop !== null && str_contains($mail->render(), 'Stop these emails'));

    // A price that drops into the search is news too.
    app(Listings::class)->save(Listing::query()->where('price', 950000)->sole(), ['price' => 790000], null);
    $send();
    Mail::assertQueued(LetterMail::class, 2);
});

it('keeps daily alerts for the day, and leaves out a home that has gone', function (): void {
    $user = User::factory()->create();
    app(Alerts::class)->save($user, Filters::from(['places' => ['3220']]), 'Geelong', 'daily');
    $one = ($this->home)();
    ($this->home)();
    app(Listings::class)->save($one, ['status' => 'withdrawn'], null);
    $this->artisan('search:alerts', ['often' => 'instant']);
    Mail::assertNothingOutgoing();
    $this->artisan('search:alerts', ['often' => 'daily']);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->letter->title === 'A new home for you');
});

it('stops alerts from the email with one press, and only with our link', function (): void {
    $search = app(Alerts::class)->save(User::factory()->create(), Filters::from([]), 'All', 'instant');
    $this->get("/searches/{$search->id}/stop")->assertForbidden();
    $this->get(URL::signedRoute('searches.stop', ['id' => $search->id]))->assertOk();
    expect($search->refresh()->often)->toBe('never');
});

it('shares a folder with people who have the link, and nobody else', function (): void {
    $home = ($this->home)();
    [$mia, $tom, $eve] = User::factory()->count(3)->create();
    $this->actingAs($mia)->postJson("/saved/homes/{$home->id}", ['on' => true])->assertJson(['saved' => true]);
    $folder = Folder::query()->sole();
    $saved = DB::table('saved_homes')->value('id');
    $this->actingAs($eve)->put("/saved/homes/{$saved}", ['note' => 'x'])->assertNotFound();
    $this->get('/saved')->assertInertia(fn ($page) => $page->has('folders', 0));

    $this->actingAs($tom)->get("/saved/join/{$folder->token}")->assertRedirect("/saved/folders/{$folder->id}");
    $this->put("/saved/homes/{$saved}", ['note' => 'Love the garden'])->assertSessionHasNoErrors();
    $this->get('/saved')->assertInertia(fn ($page) => $page->where('folders.0.homes.0.note', 'Love the garden')->where('folders.0.link', null));

    $this->actingAs($mia)->delete("/saved/folders/{$folder->id}/people/{$tom->id}");
    $this->actingAs($tom)->get("/saved/join/{$folder->token}")->assertNotFound();
    $this->get('/saved')->assertInertia(fn ($page) => $page->has('folders', 0));
});

it('rebuilds itself, and drops homes that are no longer public', function (): void {
    $one = ($this->home)();
    $two = ($this->home)();
    DB::table('listings')->where('id', $one->id)->update(['status' => 'draft']);
    DB::table('search_homes')->where('listing_id', $two->id)->delete();
    $this->artisan('search:rebuild')->assertSuccessful();
    expect(DB::table('search_homes')->pluck('listing_id')->all())->toBe([$two->id]);
});

it('allows the map address in the page rules only when a map is on', function (): void {
    expect($this->get('/search')->headers->get('Content-Security-Policy'))->not->toContain('tiles.example.test');
    Integration::query()->create(['service' => 'other-map', 'credentials' => ['style' => 'https://tiles.example.test/style.json?key=1'], 'is_on' => true]);
    expect($this->get('/search')->headers->get('Content-Security-Policy'))->toContain("connect-src 'self' https://tiles.example.test;");

    // Someone who starts on another page and walks on to a home keeps the rules of the first page. So that page names the map too.
    foreach (['/', '/login', '/agents'] as $first) {
        expect($this->get($first)->headers->get('Content-Security-Policy'))->toContain("connect-src 'self' https://tiles.example.test;")->toContain('frame-src https://www.youtube-nocookie.com https://player.vimeo.com https://my.matterport.com;');
    }
});

it('does not exist while its switch is off', function (): void {
    app(Features::class)->change('search.site', Audience::Off, 'test');
    $this->get('/search')->assertNotFound();
    $this->getJson('/search/pins?box=1,1,2,2')->assertNotFound();
});

it('shows the newest first, and filters by day, bonus and best match only when asked', function (): void {
    $old = ($this->home)(['street_number' => '1', 'published_at' => now()->subDays(20), 'features' => ['Pool', 'Study']]);
    $new = ($this->home)(['street_number' => '2', 'published_at' => now()->subDay(), 'features' => ['Study']]);
    $old->forceFill(['bonus' => 2000])->save();
    app(Listings::class)->touched($old, ['bonus']);

    expect(($this->find)([]))->toBe([$new->id, $old->id])->and(($this->find)(['sort' => 'old']))->toBe([$old->id, $new->id])
        ->and(($this->find)(['days' => 7]))->toBe([$new->id])->and(($this->find)(['snb' => 1]))->toBe([$old->id])
        ->and(($this->find)(['features' => 'Pool,Study']))->toBe([$old->id])->and(($this->find)(['features' => 'Pool,Study', 'sort' => 'match']))->toBe([$old->id, $new->id]);
});

it('opens the map around Geelong when nobody chose a place', function (): void {
    ($this->home)();
    expect($this->getJson('/search/edges?beds=5&max=1')->assertOk()->json())->toBe([144.10, -38.35, 144.72, -37.98])
        // A chosen place without a home: nowhere to show, and the map shows Australia.
        ->and($this->getJson('/search/edges?places=lara-vic-3212&beds=5&max=1')->assertOk()->getContent())->toBe('[]');
});

it('finds an exact number, a floor size, an auction, a new home and a part of the map', function (): void {
    $two = ($this->home)(['beds' => 2, 'building_m2' => 80, 'is_new' => true]);
    $three = ($this->home)(['beds' => 3, 'street_number' => '5', 'building_m2' => 200, 'auction_at' => now()->addWeek(), 'is_new' => false]);
    $offer = ($this->home)(['beds' => 4, 'street_number' => '9', 'status' => 'under_offer', 'land_m2' => 900]);
    expect(($this->find)(['beds' => 2]))->toEqualCanonicalizing([$two->id, $three->id, $offer->id])->and(($this->find)(['beds' => 2, 'exact' => 'beds']))->toBe([$two->id])
        ->and(($this->find)(['floor' => 100]))->toBe([$three->id])->and(($this->find)(['floormax' => 100]))->toBe([$two->id])->and(($this->find)(['landmax' => 1000, 'land' => 800]))->toBe([$offer->id])
        ->and(($this->find)(['method' => 'auction']))->toBe([$three->id])->and(($this->find)(['method' => 'private']))->toEqualCanonicalizing([$two->id, $offer->id])
        ->and(($this->find)(['age' => 'new']))->toBe([$two->id])->and(($this->find)(['age' => 'established']))->toBe([$three->id])->and(($this->find)(['firm' => '1']))->toEqualCanonicalizing([$two->id, $three->id]);

    // Only what is in sight on the map.
    $lara = ($this->home)(['suburb' => 'Lara', 'postcode' => '3212']);
    expect(($this->find)(['box' => '144.38,-38.05,144.44,-38.0']))->toBe([$lara->id])->and(Filters::from(['box' => '1,2,3'])->box)->toBe([])->and(Filters::from(['exact' => 'beds'])->exact)->toBe([]);
});

it('counts the homes with each feature, whatever is ticked already', function (): void {
    ($this->home)(['features' => ['Pool', 'Wine cellar']]);
    ($this->home)(['street_number' => '5', 'features' => ['Pool']]);
    $this->getJson('/search/features?features=Wine%20cellar')->assertOk()->assertExactJson(['Pool' => 2, 'Wine cellar' => 1]);
    $this->get('/search')->assertInertia(fn ($page) => $page->where('groups.0.label', 'General')->where('groups.5.label', 'Accessibility')->where('groups.6.label', 'Commercial')->has('groups', 7)->has('spots', 2));
});

it('shows homes with some of the features when none has them all, and says which', function (): void {
    $two = ($this->home)(['features' => ['Pool', 'Study', 'Own words']]);
    $one = ($this->home)(['street_number' => '5', 'features' => ['Study']]);
    ($this->home)(['street_number' => '7', 'features' => ['Shed']]);
    expect((array) $this->get('/search?features=Pool,Study,Wine%20cellar')->inertiaProps('filters'))->toHaveKey('some', true);
    $this->get('/search?features=Pool,Study,Wine%20cellar')->assertInertia(fn ($page) => $page->where('total', 2)->where('homes.0.id', $two->id)->where('homes.0.wishes', ['Pool', 'Study'])->where('homes.1.id', $one->id)->where('homes.1.wishes', ['Study']));
    // When a home has them all, only that one shows.
    $this->get('/search?features=Pool,Study')->assertInertia(fn ($page) => $page->where('total', 1));
    $this->getJson("/search/features/{$two->id}")->assertOk()->assertJsonPath('0.items', ['Own words'])->assertJsonPath('1.items', ['Study'])->assertJsonPath('2.items', ['Pool']);
    $this->getJson('/search/features/999999')->assertNotFound();
});

it('puts homes side by side for everybody, four at most', function (): void {
    $home = ($this->home)(['features' => ['Pool', 'Own words'], 'building_m2' => 180]);
    $gone = ($this->home)(['status' => 'draft']);
    $this->get("/search/compare?homes={$home->id},{$gone->id},x")->assertOk()->assertInertia(fn ($page) => $page->component('search/compare')->has('homes', 1)->where('homes.0.floor', 180)->where('homes.0.groups', [['label' => 'General', 'items' => ['Own words']], ['label' => 'Outdoor', 'items' => ['Pool']]]));
    $this->get('/search/compare')->assertOk()->assertInertia(fn ($page) => $page->has('homes', 0));
});

it('keeps a home in a chosen folder or a new one, and never in the folder of someone else', function (): void {
    $home = ($this->home)();
    $this->actingAs($me = User::factory()->create());
    $this->postJson("/saved/homes/{$home->id}", ['on' => true])->assertOk()->assertJson(['folder' => 'Saved homes']);
    $this->postJson("/saved/homes/{$home->id}", ['on' => true, 'name' => 'Near Mum'])->assertOk()->assertJson(['folder' => 'Near Mum']);
    expect(array_column($this->getJson('/saved/folders')->assertOk()->json(), 'name'))->toBe(['Saved homes', 'Near Mum']);
    $theirs = Folder::firstOf(User::factory()->create());
    $this->postJson("/saved/homes/{$home->id}", ['on' => true, 'folder' => $theirs->id])->assertNotFound();
    expect(DB::table('saved_homes')->where('user_id', $me->id)->count())->toBe(2);
});
