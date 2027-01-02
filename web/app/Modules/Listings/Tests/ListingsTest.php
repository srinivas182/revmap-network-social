<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Integration;
use App\Modules\Listings\BadPhoto;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\MakePhoto;
use App\Modules\Listings\Media;
use App\Modules\Listings\PhotoFetcher;
use App\Modules\Listings\PhotoMaker;
use App\Modules\Listings\SellerHomes;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('media');
    // The price guide of Victoria has tests of its own.
    app(Settings::class)->set('listings.guide-needed', false, 'test');
});

function agent(?Agency $agency = null, Role $role = Role::Agent, string $status = 'active'): User
{
    $user = User::factory()->create();
    $membership = app(People::class)->add($user, $role, $agency, $status);
    $user->forceFill(['last_role' => (string) $membership->id])->save();

    return $user;
}

/** @param array<string, mixed> $change */
function home(User $agent, array $change = []): Listing
{
    $membership = Membership::query()->where('user_id', $agent->id)->latest('id')->first();
    $listing = Listing::query()->create([
        'agency_id' => $membership?->agency_id, 'agent_id' => $agent->id, 'kind' => 'residential', 'category' => 'House', 'street_number' => '12', 'street' => 'Sample Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220',
        'beds' => 4, 'baths' => 2, 'land_m2' => 600, 'price' => 865000, 'headline' => 'A home', 'description' => str_repeat('good words here ', 10), ...$change,
    ]);
    // A house needs four photos before it can go live.
    foreach (['a', 'b', 'c', 'd'] as $at => $key) {
        $listing->media()->create(['kind' => 'photo', 'source' => 'x', 'source_key' => str_repeat($key, 64), 'status' => 'ready', 'position' => $at]);
    }

    return $listing->load('media');
}

it('adds a home from address to live', function (): void {
    $this->actingAs($agent = agent());
    $this->post('/listings', ['kind' => 'residential', 'is_rental' => false, 'street_number' => '12', 'street' => 'Sample Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220'])->assertRedirect();
    $home = Listing::query()->sole();
    $this->post("/listings/{$home->id}/status", ['status' => 'active'])->assertSessionHasErrors('status');

    $this->put("/listings/{$home->id}", ['category' => 'House', 'beds' => 3, 'baths' => 1, 'land_m2' => 450, 'price' => 700000]);
    $this->post("/listings/{$home->id}/photos", ['photos' => [UploadedFile::fake()->image('front.jpg', 2400, 1600)]])->assertSessionHasNoErrors();
    expect($home->refresh()->load('media')->missing())->toContain('4 photos or more');
    $this->post("/listings/{$home->id}/photos", ['photos' => [UploadedFile::fake()->image('kitchen.jpg', 2000, 1500), UploadedFile::fake()->image('garden.jpg', 1900, 1400), UploadedFile::fake()->image('bath.jpg', 1800, 1300)]])->assertSessionHasNoErrors();
    $draft = $this->postJson("/listings/{$home->id}/draft")->assertOk()->json();
    expect($draft['byAi'])->toBeFalse();
    $this->put("/listings/{$home->id}", ['headline' => $draft['headline'], 'description' => $draft['description']]);
    $this->post("/listings/{$home->id}/status", ['status' => 'active'])->assertSessionHasNoErrors();

    expect($home->refresh()->status)->toBe(Status::Active)->and($home->published_at)->not->toBeNull();
    $this->get("/listings/{$home->id}")->assertOk();
    $this->get('/listings')->assertOk();
    $this->assertDatabaseHas('event_log', ['name' => 'listing.changed']);
    expect(DB::table('listing_events')->where('user_id', $agent->id)->count())->toBe(4);
});

it('allows only sensible moves', function (string $from, bool $rental, string $to, bool $right): void {
    $home = home(agent(), ['status' => $from, 'is_rental' => $rental, 'rent_week' => 500]);
    $move = fn () => app(Listings::class)->move($home, Status::from($to), null);
    $right ? $move() : expect($move)->toThrow(ValidationException::class);
    expect($home->refresh()->status->value)->toBe($right ? $to : $from);
})->with([
    ['draft', false, 'active', true], ['draft', false, 'sold', false], ['active', false, 'under_offer', true], ['under_offer', false, 'sold', true], ['active', false, 'let', false], ['active', true, 'let', true],
    ['let', true, 'active', false], ['let', true, 'draft', false], ['sold', false, 'active', false], ['early_access', false, 'active', true], ['withdrawn', false, 'active', true], ['coming_soon', false, 'under_offer', true],
]);

it('knows what each kind of property needs', function (string $kind, bool $rental, array $give): void {
    $home = Listing::query()->create(['agent_id' => agent()->id, 'kind' => $kind, 'is_rental' => $rental, 'street' => 'A Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'category' => 'Other', 'headline' => 'H', 'description' => str_repeat('words ', 25), ...$give]);
    array_map(fn (string $key) => $home->media()->create(['kind' => 'photo', 'source_key' => $key]), ['a', 'b', 'c', 'd']);
    expect($home->load('media')->missing())->toBe([]);
})->with([
    ['residential', false, ['beds' => 2, 'baths' => 1, 'price' => 640000, 'show_price' => false]], ['residential', true, ['beds' => 2, 'baths' => 1, 'rent_week' => 450]], ['land', false, ['price' => 400000, 'land_m2' => 600]],
    ['rural', false, ['price' => 900000, 'land_m2' => 40000]], ['commercial', false, ['price' => 900000, 'building_m2' => 120]], ['commercial', true, ['rent_week' => 900, 'building_m2' => 80]], ['residential', false, ['beds' => 2, 'baths' => 1, 'price_text' => 'Contact agent', 'external_id' => 'C1']], ['business', false, ['price' => 90000]], ['holiday', true, ['beds' => 2, 'baths' => 1, 'rent_week' => 1500]],
]);

it('never shows one agency another agency\'s listing', function (): void {
    $mine = Agency::query()->create(['name' => 'Mine', 'owner_id' => User::factory()->create()->id]);
    $theirs = Agency::query()->create(['name' => 'Theirs', 'owner_id' => User::factory()->create()->id]);
    $home = home(agent($theirs));
    $photo = $home->media->first()?->id;

    foreach ([agent($mine), agent($mine, Role::Agency), agent($mine, Role::Staff), agent()] as $stranger) {
        $this->actingAs($stranger)->get("/listings/{$home->id}")->assertNotFound();
        $this->put("/listings/{$home->id}", ['price' => 1])->assertNotFound();
        $this->post("/listings/{$home->id}/status", ['status' => 'withdrawn'])->assertNotFound();
        $this->delete("/listings/{$home->id}/photos/{$photo}")->assertNotFound();
        expect($this->get('/listings')->inertiaProps('listings'))->toBe([]);
    }

    $this->actingAs(agent($theirs, Role::Agency))->get("/listings/{$home->id}")->assertOk();
    $this->actingAs(agent($theirs))->get("/listings/{$home->id}")->assertNotFound();
});

it('stops an agent who is not approved from publishing', function (): void {
    $home = home($agent = agent(status: 'waiting'));
    $this->actingAs($agent)->get('/listings/new')->assertRedirect('/checks');
    $this->post("/listings/{$home->id}/status", ['status' => 'active']);
    expect($home->refresh()->status)->toBe(Status::Draft);
});

it('leaves a CRM listing to the CRM', function (): void {
    $home = home($agent = agent(), ['external_id' => 'R1', 'status' => 'active']);
    $this->actingAs($agent)->put("/listings/{$home->id}", ['price' => 1])->assertConflict();
    $this->post("/listings/{$home->id}/status", ['status' => 'sold'])->assertConflict();
});

it('makes three sizes, turned upright, with no location inside', function (): void {
    $made = app(PhotoMaker::class)->make(7, (string) UploadedFile::fake()->image('x.jpg', 2400, 1600)->get());
    foreach (Media::SIZES as $size => $width) {
        $file = (string) Storage::disk('media')->get("{$made['path']}-{$size}.webp");
        expect(getimagesizefromstring($file)[0] ?? 0)->toBe($width)->and($file)->not->toContain('Exif');
    }
    $this->get("/media/{$made['place']}/{$made['path']}-s.webp")->assertOk()->assertHeader('Content-Type', 'image/webp');
    expect($this->get("/media/{$made['place']}/{$made['path']}-s.webp")->headers->get('Cache-Control'))->toContain('immutable');
    $this->get('/media/s/../../.env')->assertNotFound();
});

it('lets one bad photo fail alone', function (): void {
    Http::fake(['93.184.216.34/good.jpg' => Http::response((string) UploadedFile::fake()->image('g.jpg', 800, 600)->get()), '93.184.216.34/bad.jpg' => Http::response('not a photo')]);
    $home = home(agent());
    $good = $home->media()->create(['kind' => 'photo', 'source' => 'https://93.184.216.34/good.jpg', 'source_key' => 'g']);
    $bad = $home->media()->create(['kind' => 'photo', 'source' => 'https://93.184.216.34/bad.jpg', 'source_key' => 'b']);
    MakePhoto::dispatch($bad->id);
    MakePhoto::dispatch($good->id);

    expect($bad->refresh()->status)->toBe('failed')->and($bad->error)->toContain('not a photo')->and($good->refresh()->status)->toBe('ready');
});

it('refuses photo addresses inside our own network', function (string $url): void {
    Http::fake(['93.184.216.34/*' => Http::response(status: 302, headers: ['Location' => 'http://169.254.169.254/latest'])]);
    expect(fn () => app(PhotoFetcher::class)->fetch($url))->toThrow(BadPhoto::class);
})->with(['http://127.0.0.1/a.jpg', 'http://10.0.0.5/a.jpg', 'http://169.254.169.254/latest', 'http://localhost/a.jpg', 'file:///etc/passwd', 'http://93.184.216.34:6379/', 'https://93.184.216.34/moves-inside.jpg']);

it('drafts with AI from facts only, and falls back when the AI is down', function (): void {
    app(Features::class)->change('assistant.tools', Audience::Everyone, 'test');
    Integration::query()->create(['service' => 'anthropic', 'credentials' => ['api_key' => 'sk-ant-test'], 'is_on' => true]);
    Http::fakeSequence('api.anthropic.com/*')->push(['content' => [['type' => 'text', 'text' => "Room to grow in Geelong\n\nA calm home with four bedrooms."]]])->pushStatus(500);
    $home = home($agent = agent(), ['features' => ['Pool']]);
    $this->actingAs($agent)->postJson("/listings/{$home->id}/draft")->assertJson(['headline' => 'Room to grow in Geelong', 'byAi' => true]);
    Http::assertSent(fn ($request): bool => str_contains((string) $request['messages'][0]['content'], 'Pool') && ! str_contains((string) $request['messages'][0]['content'], 'Sample Street'));
    $this->postJson("/listings/{$home->id}/draft")->assertOk()->assertJson(['byAi' => false]);
});

it('shows the day and the price of a sale, to the agent and to the owner', function (): void {
    $home = Listing::query()->create(['agent_id' => ($user = User::factory()->create())->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'sold', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 540000, 'sold_price' => 545000, 'show_sold_price' => false, 'sold_on' => '2026-12-27', 'published_at' => '2026-12-01']);
    expect(app(SellerHomes::class)->of([$home->id])[$home->id]->price)->toBe('$545,000');
    $home->update(['status' => 'active', 'sold_price' => null]);
    expect(app(SellerHomes::class)->of([$home->id])[$home->id]->price)->not->toBe('$545,000');
});

it('never writes the suburb twice', function (string $street, string $suburb, string $clean): void {
    $home = app(Listings::class)->save(home($agent = agent()), ['street' => $street, 'suburb' => $suburb], $agent);

    expect($home->refresh()->street)->toBe($clean)->and($home->address())->toBe("12 {$clean}, {$suburb} VIC 3220");
})->with([
    ['Example Road Lara', 'Lara', 'Example Road'],
    ['Old Example Rd OCEAN GROVE', 'Ocean Grove', 'Old Example Rd'],
    ['Sample Street, Geelong', 'Geelong', 'Sample Street'],
    ['Torquay Road', 'Torquay', 'Torquay Road'],
    ['Old Torquay', 'Torquay', 'Old Torquay'],
    ['Ocean Grove', 'Ocean Grove', 'Ocean Grove'],
    ['The Esplanade', 'Torquay', 'The Esplanade'],
]);

it('saves an active home again and again without touching its status', function (): void {
    $this->actingAs($agent = agent());
    $home = home($agent, ['status' => 'active', 'published_at' => now()]);

    foreach ([['beds' => 5, 'go' => 'photos'], ['features' => ['Shed'], 'go' => 'photos'], ['headline' => 'New words', 'go' => 'price']] as $step) {
        $this->put("/listings/{$home->id}", $step)->assertSessionHasNoErrors();
    }

    expect($home->refresh())->status->toBe(Status::Active)->beds->toBe(5)->headline->toBe('New words');
});

it('keeps the price, the words and the address of a home that is live', function (): void {
    $this->actingAs($agent = agent());
    $home = home($agent, ['status' => 'active', 'published_at' => now()]);
    $was = $home->refresh()->only(['price', 'headline', 'suburb']);

    foreach (['price' => 'price', 'headline' => 'words', 'suburb' => 'address'] as $field => $step) {
        $this->put("/listings/{$home->id}", [$field => null, 'at' => $step, 'must' => true, 'go' => 'check'])->assertSessionHasErrors($field === 'suburb' ? 'street' : $field);
        $this->put("/listings/{$home->id}", [$field => null, 'go' => 'details'])->assertSessionHasErrors();
    }

    expect($home->refresh()->only(['price', 'headline', 'suburb']))->toBe($was);
});

it('keeps what was typed, says what a step still needs, and brings nobody further without it', function (): void {
    $this->actingAs($agent = agent());
    $home = home($agent, ['headline' => null, 'description' => null, 'price' => null, 'land_m2' => null]);
    $this->put("/listings/{$home->id}", ['headline' => 'By the sea', 'description' => 'Short', 'at' => 'words', 'must' => true, 'go' => 'price'])->assertSessionHasErrors('description')->assertSessionDoesntHaveErrors('headline');
    expect($home->refresh()->headline)->toBe('By the sea');
    // Going back or later never asks.
    $this->put("/listings/{$home->id}", ['description' => 'Still short', 'go' => 'details'])->assertSessionHasNoErrors()->assertRedirect("/listings/{$home->id}/edit?step=details");
    $this->put("/listings/{$home->id}", ['beds' => 3, 'at' => 'details', 'must' => true, 'go' => 'photos'])->assertSessionHasErrors('land_m2');
    $this->put("/listings/{$home->id}", ['price_text' => '', 'show_price' => false, 'at' => 'price', 'must' => true, 'go' => 'check'])->assertSessionHasErrors('price');
    $this->put("/listings/{$home->id}", ['price' => 850000, 'price_text' => '', 'show_price' => false, 'at' => 'price', 'must' => true, 'go' => 'check'])->assertSessionHasNoErrors();
    expect($home->refresh()->priceLabel())->toBe('Contact agent')->and(array_column($home->load('media')->gaps(), 'field'))->toBe(['land_m2', 'description']);
});
