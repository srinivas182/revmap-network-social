<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Leads\Board;
use App\Modules\Leads\Contracts\HomeBuyers;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Listings\PhotoMaker;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Mail::fake();
    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agent = User::factory()->create(['name' => 'Noah Reid']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $role = app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->owner->forceFill(['last_role' => (string) $role->id])->save();
    app(People::class)->add($this->agent, Role::Agent, $this->agency, 'active');
    $this->home = fn (array $with = []): Listing => Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->owner->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '14', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', ...$with]);
    $this->found = fn (string $query): array => array_column($this->actingAs($this->owner)->get("/listings?{$query}")->inertiaProps('listings'), 'id');
});

it('finds a home by any part of its address', function (string $words): void {
    $home = ($this->home)(['unit' => '2']);
    ($this->home)(['street_number' => '9', 'street' => 'Hill Street', 'suburb' => 'Leopold', 'postcode' => '3224']);
    expect(($this->found)('search='.urlencode($words)))->toBe([$home->id]);
    expect(array_column($this->actingAs(staff())->get('/admin/listings?search='.urlencode($words))->inertiaProps('listings'), 'id'))->toBe([$home->id]);
})->with(['VIC 3220', '2/14 Bay Rd, Geelong VIC 3220', 'geelong', 'Victoria 3220', 'Bay Road Geelong']);

it('shows homes by type, sale or rent, and agent', function (): void {
    $sale = ($this->home)();
    $rent = ($this->home)(['is_rental' => true, 'agent_id' => $this->agent->id]);
    $land = ($this->home)(['kind' => 'land', 'category' => 'Land', 'street_number' => '20']);
    expect(($this->found)('for=rent'))->toBe([$rent->id])->and(($this->found)('kind=land'))->toBe([$land->id])->and(($this->found)("agent={$this->agent->id}"))->toBe([$rent->id])->and(($this->found)('kind=residential&for=sale'))->toBe([$sale->id]);
});

it('stops the same address at the first step', function (): void {
    $home = ($this->home)();
    $new = ['kind' => 'residential', 'is_rental' => false, 'unit' => '', 'street_number' => '14', 'street' => 'bay road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220'];
    $this->actingAs($this->owner)->post('/listings', $new)->assertSessionHasErrors(['same' => (string) $home->id]);
    expect(Listing::query()->count())->toBe(1);
    $this->post('/listings', [...$new, 'is_rental' => true])->assertSessionHasNoErrors();
    $this->post('/listings', [...$new, 'unit' => '3'])->assertSessionHasNoErrors();
});

it('makes a rental of a draft that was saved as a sale', function (): void {
    $home = ($this->home)(['status' => 'draft', 'price' => 500, 'price_text' => null]);
    $this->actingAs($this->owner)->put("/listings/{$home->id}", ['is_rental' => true, 'rent_week' => 500, 'price' => null, 'price_text' => '', 'go' => 'price'])->assertSessionHasNoErrors()->assertRedirect("/listings/{$home->id}/edit?step=price");
    expect($home->refresh()->only(['is_rental', 'rent_week', 'price']))->toBe(['is_rental' => true, 'rent_week' => 500, 'price' => null]);
});

it('keeps a home that is off the market as it is', function (): void {
    $home = ($this->home)(['status' => 'withdrawn', 'headline' => 'As it was']);
    $this->actingAs($this->owner)->put("/listings/{$home->id}", ['headline' => 'Another one'])->assertConflict();
    expect($home->refresh()->headline)->toBe('As it was');
    $this->post("/listings/{$home->id}/status", ['status' => 'draft']);
    $this->put("/listings/{$home->id}", ['headline' => 'Another one'])->assertSessionHasNoErrors();
});

it('writes down who bought the home, only for the agent', function (): void {
    $home = ($this->home)();
    $this->actingAs($this->owner)->post("/listings/{$home->id}/status", ['status' => 'sold', 'buyer' => ['name' => '', 'phone' => '0412 345 678']])->assertSessionHasErrors('buyer.name');
    $this->post("/listings/{$home->id}/status", ['status' => 'sold', 'buyer' => ['name' => 'Ben Buyer', 'phone' => '0412']])->assertSessionHasErrors('buyer.phone');
    $this->post("/listings/{$home->id}/status", ['status' => 'sold', 'sold_price' => 800000, 'buyer' => ['name' => 'Ben Buyer', 'phone' => '0412 345 678']])->assertSessionHasNoErrors();
    expect($home->refresh()->status)->toBe(Status::Sold)->and(app(HomeBuyers::class)->of($home->id))->toMatchArray(['name' => 'Ben Buyer', 'lead' => null]);
    $page = $this->get("/listings/{$home->id}")->assertInertia(fn ($page) => $page->where('buyer.name', 'Ben Buyer'));
    expect(json_encode($page->inertiaProps('history')))->not->toContain('Ben Buyer');
});

it('finds the enquiry of a buyer whom the agent typed by hand', function (array $typed, bool $isFound): void {
    $home = ($this->home)();
    $lead = Lead::query()->create(['board' => "a:{$this->agency->id}", 'list' => 'ask', 'kind' => 'home', 'subject_id' => $home->id, 'agent_id' => $this->owner->id, 'stage_id' => Board::stages("a:{$this->agency->id}")->firstOrFail()->id, 'name' => 'Anna Field', 'email' => 'anna@example.test', 'phone' => '+61412345678', 'about' => 'Bay Road', 'agreed' => 'yes', 'moved_at' => now()]);
    $this->actingAs($this->owner)->post("/listings/{$home->id}/status", ['status' => 'sold', 'sold_price' => 830000, 'buyer' => $typed])->assertSessionHasNoErrors();
    expect(app(HomeBuyers::class)->of($home->id)['lead'])->toBe($isFound ? $lead->id : null)->and($lead->refresh()->stage->kind)->toBe($isFound ? 'won' : 'open');
})->with([
    'email' => [['name' => 'A. Field', 'email' => 'Anna@Example.test'], true], 'mobile' => [['name' => 'Anna', 'phone' => '0412 345 678'], true], 'the whole name' => [['name' => 'anna  field'], true],
    'only a first name' => [['name' => 'Anna'], false], 'somebody else' => [['name' => 'Ben Buyer', 'phone' => '0412 999 888'], false],
]);

it('makes a new listing from a home that was let, and leaves the old one alone', function (): void {
    Storage::fake('local');
    Storage::fake('media');
    $home = ($this->home)(['is_rental' => true, 'rent_week' => 650, 'price' => null, 'status' => 'let', 'package' => '3', 'bonus' => 90, 'headline' => 'Close to the beach', 'beds' => 3]);
    $made = app(PhotoMaker::class)->make($home->id, (string) UploadedFile::fake()->image('front.jpg', 1600, 1000)->get());
    $photo = $home->media()->create([...$made, 'kind' => 'photo', 'source' => null, 'source_key' => 'a', 'status' => 'ready', 'position' => 1]);
    $this->actingAs($this->owner)->get("/listings/{$home->id}/edit")->assertRedirect("/listings/{$home->id}")->assertSessionHas('message', Listing::LET);
    $this->put("/listings/{$home->id}", ['headline' => 'Other'])->assertConflict();
    $this->post("/listings/{$home->id}/status", ['status' => 'draft'])->assertConflict();

    $this->post("/listings/{$home->id}/copy")->assertSessionHasNoErrors();
    $new = Listing::query()->latest('id')->firstOrFail();
    expect($new->id)->not->toBe($home->id)->and($new->status)->toBe(Status::Draft)->and($new->headline)->toBe('Close to the beach')->and($new->rent_week)->toBe(650)->and($new->beds)->toBe(3)->and($new->package)->toBeNull()->and($new->bonus)->toBeNull()->and($home->refresh()->status)->toBe(Status::Let);
    $copy = $new->media()->sole();
    expect($copy->status)->toBe('ready')->and($copy->path)->not->toBe($photo->path);
    // Taking the photo out of the new listing leaves the old one whole.
    $this->delete("/listings/{$new->id}/photos/{$copy->id}");
    expect(app(FileStore::class)->get($photo->place, "{$photo->path}-l.webp"))->not->toBeNull();
    // Pressed twice is one new listing. A home that is not let has no such button.
    $this->post("/listings/{$home->id}/copy")->assertRedirect("/listings/{$new->id}/edit?step=price");
    $this->post("/listings/{$new->id}/copy")->assertConflict();
    expect(Listing::query()->count())->toBe(2);
});
