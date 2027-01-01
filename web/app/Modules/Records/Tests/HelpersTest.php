<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Media;
use App\Modules\Records\Helper;
use App\Modules\Records\Photo;
use App\Modules\Records\Record;
use App\Modules\Records\Thing;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    Mail::fake();
    app(Features::class)->change('module.records', Audience::Everyone, 'test');
    $this->ann = User::factory()->create(['name' => 'Ann Owner']);
    $this->actingAs($this->ann)->post('/property-card', ['street_number' => '5', 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'category' => 'House', 'beds' => 3, 'baths' => 2]);
    $this->card = (int) DB::table('property_cards')->value('id');
    $this->get("/property-card/{$this->card}")->assertOk();
    $this->home = Record::query()->sole();
    [$this->hall, $this->living, $this->kitchen] = $this->home->rooms->pluck('id')->all();
    $this->file = fn (): array => ['key' => (string) Str::uuid(), 'photo' => UploadedFile::fake()->image('a.jpg', 900, 600)];
    $this->mine = fn (int $room) => $this->actingAs($this->ann)->postJson("/property-card/{$this->card}/photos", [...($this->file)(), 'room' => $room])->assertOk()->json('photo');
    $this->help = function (array $rooms, int $days = 7): string {
        $this->actingAs($this->ann)->post("/property-card/{$this->card}/helpers", ['name' => 'Tom', 'kind' => 'Photographer', 'days' => $days, 'rooms' => $rooms])->assertSessionHasNoErrors();
        auth()->logout();

        return '/property-card/help/'.Helper::query()->latest('id')->firstOrFail()->token;
    };
});

it('lets a helper add to the chosen rooms, without an account', function (): void {
    $secret = ($this->mine)($this->kitchen);
    $this->post("/property-card/{$this->card}/things", ['name' => 'Oven', 'brand' => 'Secretbrand', 'serial' => 'SN-1', 'paid' => '900', 'stays' => true, 'room_id' => $this->kitchen]);
    $this->put("/property-card/{$this->card}/rooms/{$this->kitchen}", ['notes' => 'The safe is here']);
    $at = ($this->help)([$this->kitchen]);
    $page = $this->get($at)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertInertia(fn ($page) => $page->component('records/helper')->has('rooms', 1)->where('rooms.0.title', 'Kitchen')->where('rooms.0.photos', [])->where('rooms.0.things', []));
    expect($page->getContent())->not->toContain('Secretbrand')->not->toContain('The safe')->not->toContain($secret['key'])->not->toContain('SN-1')->not->toContain($this->ann->email);
    $this->get("{$at}/photos/{$secret['key']}")->assertNotFound();
    $this->deleteJson("{$at}/photos/{$secret['key']}")->assertNotFound();

    $key = $this->postJson("{$at}/photos", [...($this->file)(), 'room' => $this->kitchen])->assertOk()->json('photo.key');
    $this->get("{$at}/photos/{$key}")->assertOk();
    $this->put("{$at}/rooms/{$this->kitchen}", ['long_m' => 5, 'notes' => 'changed', 'name' => 'changed'])->assertSessionHasNoErrors();
    $this->post("{$at}/things", ['room_id' => $this->kitchen, 'name' => 'Fridge', 'serial' => 'X', 'paid' => '1'])->assertSessionHasNoErrors();
    $room = $this->home->rooms()->find($this->kitchen);
    expect($room->long_m)->toBe(5.0)->and($room->notes)->toBe('The safe is here')->and($room->name)->toBeNull()->and(Photo::query()->where('key', $key)->sole()->by)->toBe('Tom')->and(Thing::query()->where('name', 'Fridge')->sole()->serial)->toBeNull();
    // Once a day, however much they add.
    expect(DB::table('alerts')->where('user_id', $this->ann->id)->pluck('title')->all())->toBe(['Tom added to your Property Card']);
});

it('keeps a helper out of every other room, and out when the link ended', function (): void {
    $at = ($this->help)([$this->kitchen]);
    $this->postJson("{$at}/photos", [...($this->file)(), 'room' => $this->living])->assertUnprocessable();
    $this->put("{$at}/rooms/{$this->living}", ['floor' => 'Carpet'])->assertNotFound();
    $this->post("{$at}/things", ['room_id' => $this->living, 'name' => 'Lamp'])->assertSessionHasErrors('room_id');
    $this->get("/property-card/{$this->card}")->assertRedirect('/login');
    $this->get('/property-card/help/'.str_repeat('a', 40))->assertStatus(410);
    $this->actingAs($this->ann)->delete("/property-card/{$this->card}/helpers/".Helper::query()->sole()->id);
    auth()->logout();
    $this->get($at)->assertStatus(410);
    $this->postJson("{$at}/photos", [...($this->file)(), 'room' => $this->kitchen])->assertStatus(410);
    $late = ($this->help)([$this->kitchen], 1);
    $this->travel(25)->hours();
    $this->get($late)->assertStatus(410);
    // Only the owner makes and ends links.
    $this->actingAs(User::factory()->create())->post("/property-card/{$this->card}/helpers", ['name' => 'Eve', 'kind' => 'Other', 'days' => 7, 'rooms' => [$this->kitchen]])->assertNotFound();
    expect(Photo::query()->count())->toBe(0);
});

it('lets the owner keep what a helper added, or take it out and have the old sizes back', function (): void {
    $this->put("/property-card/{$this->card}/rooms/{$this->kitchen}", ['long_m' => 4, 'floor' => 'Timber']);
    $add = function (): void {
        $at = ($this->help)([$this->kitchen]);
        $this->postJson("{$at}/photos", [...($this->file)(), 'room' => $this->kitchen])->assertOk();
        $this->put("{$at}/rooms/{$this->kitchen}", ['long_m' => 9]);
        $this->put("{$at}/rooms/{$this->kitchen}", ['long_m' => 8, 'wide_m' => 3]);
        $this->post("{$at}/things", ['room_id' => $this->kitchen, 'name' => 'Fridge']);
        $this->actingAs($this->ann);
    };
    $room = fn () => $this->home->rooms()->find($this->kitchen);
    $say = fn (array $with) => $this->post("/property-card/{$this->card}/news", $with)->assertSessionHasNoErrors();
    $add();
    $this->get("/property-card/{$this->card}")->assertInertia(fn ($page) => $page->where('news', ['photos' => 1, 'things' => 1, 'rooms' => 1, 'by' => ['Tom']]));
    $this->get("/property-card/{$this->card}/rooms/{$this->kitchen}")->assertInertia(fn ($page) => $page->where('photos.0.isNew', true)->where('things.0.by', 'Tom')->where('room.changedBy', 'Tom')->where('room.before.long_m', 4));
    // Nobody else decides.
    $this->actingAs(User::factory()->create())->post("/property-card/{$this->card}/news", ['keep' => false, 'what' => 'all'])->assertNotFound();
    $this->actingAs($this->ann);
    // It waits outside the PDF.
    $seen = [];
    View::composer('paper.home', function ($view) use (&$seen): void {
        $seen[] = $view->getData()['record']->things->count();
    });
    $this->get("/property-card/{$this->card}/pdf");
    $say(['keep' => false, 'what' => 'all']);
    expect($room()->long_m)->toBe(4.0)->and($room()->wide_m)->toBeNull()->and($room()->changed)->toBeNull()->and(Photo::query()->count())->toBe(0)->and(Thing::query()->count())->toBe(0);

    $add();
    $say(['keep' => true, 'what' => 'thing', 'id' => Thing::query()->sole()->id]);
    $this->get("/property-card/{$this->card}/pdf");
    expect($seen)->toBe([0, 1])->and(Photo::query()->sole()->is_new)->toBeTrue();
    // The owner types the length, so only the width is left to decide.
    $this->put("/property-card/{$this->card}/rooms/{$this->kitchen}", ['long_m' => 5]);
    $say(['keep' => false, 'what' => 'room', 'id' => $this->kitchen]);
    expect($room()->long_m)->toBe(5.0)->and($room()->wide_m)->toBeNull();
    $say(['keep' => true, 'what' => 'all']);
    $this->get("/property-card/{$this->card}")->assertInertia(fn ($page) => $page->where('news', null)->where('totals.photos', 1));
});

it('tells the owner 30 days before a warranty ends, once for each month', function (): void {
    foreach ([['Oven', '2027-03'], ['Cooktop', '2027-03'], ['Fridge', '2028-01'], ['Lamp', '2026-12']] as [$name, $month]) {
        $this->post("/property-card/{$this->card}/things", ['name' => $name, 'stays' => true, 'warranty_until' => $month]);
    }
    $said = fn (): array => DB::table('alerts')->where('user_id', $this->ann->id)->orderBy('id')->pluck('title')->all();
    $this->travelTo('2027-02-27 03:00:00');
    $this->artisan('records:warranties');
    expect($said())->toBe([]);
    $this->travelTo('2027-03-01 03:00:00');
    $this->artisan('records:warranties');
    $this->travelTo('2027-03-20 03:00:00');
    $this->artisan('records:warranties');
    expect($said())->toBe(['2 warranties end soon'])->and(DB::table('alerts')->value('words'))->toContain('Oven, Cooktop')->toContain('31 March');
});

it('keeps the link encrypted in the database', function (): void {
    $at = ($this->help)([$this->kitchen]);
    expect(json_encode(DB::table('record_helpers')->first()))->not->toContain(Str::afterLast($at, '/'));
});

it('makes a PDF with the prices only when asked', function (): void {
    ($this->mine)($this->kitchen);
    $this->post("/property-card/{$this->card}/things", ['name' => 'Oven', 'serial' => 'SN-1', 'paid' => '900', 'stays' => true, 'room_id' => $this->kitchen]);
    $seen = [];
    View::composer('paper.home', function ($view) use (&$seen): void {
        $seen[] = $view->getData()['isPrivate'];
    });
    $pdf = $this->get("/property-card/{$this->card}/pdf?prices=1")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF')->and($pdf->headers->get('Cache-Control'))->toContain('no-store');
    $this->get("/property-card/{$this->card}/pdf")->assertOk();
    expect($seen)->toBe([true, false]);
    $this->actingAs(User::factory()->create())->get("/property-card/{$this->card}/pdf")->assertNotFound();
});

it('puts what the owner chose into the draft of the listing, and never a price or a note', function (): void {
    Queue::fake();
    $photo = ($this->mine)($this->kitchen);
    ($this->mine)($this->living);
    $this->put("/property-card/{$this->card}", ['house_m2' => 180, 'features' => ['Deck']]);
    $this->put("/property-card/{$this->card}/rooms/{$this->kitchen}", ['long_m' => 5, 'wide_m' => 4, 'notes' => 'The safe is here']);
    foreach ([['Oven', true], ['Fridge', false]] as [$name, $stays]) {
        $this->post("/property-card/{$this->card}/things", ['name' => $name, 'brand' => 'Sample', 'serial' => 'SN-1', 'paid' => '901', 'stays' => $stays, 'room_id' => $this->kitchen]);
    }
    $take = ['photos' => [$photo['id']], 'features' => true, 'sizes' => true, 'stays' => true];
    $this->post("/property-card/{$this->card}/listing", $take)->assertStatus(409);
    $listing = Listing::query()->create(['agent_id' => $this->ann->id, 'created_by' => $this->ann->id, 'by_owner' => true, 'kind' => 'residential', 'features' => ['Pool'], 'description' => 'My own words.']);
    DB::table('property_cards')->update(['listing_id' => $listing->id]);
    $this->post("/property-card/{$this->card}/listing", $take)->assertSessionHasNoErrors();
    $this->post("/property-card/{$this->card}/listing", $take)->assertSessionHasNoErrors();
    $listing->refresh();
    expect($listing->description)->toBe("My own words.\n\nRoom sizes: Kitchen 5 x 4 m.\n\nStays with the home: Oven (Sample).")->and($listing->features)->toBe(['Pool', 'Deck'])->and($listing->building_m2)->toBe(180)
        ->and(Media::query()->where('listing_id', $listing->id)->pluck('caption')->all())->toBe(['Kitchen']);
    DB::table('listings')->where('id', $listing->id)->update(['status' => 'active']);
    $this->post("/property-card/{$this->card}/listing", $take)->assertStatus(409);
});

it('asks once a year, and a yes counts for another year', function (): void {
    ($this->mine)($this->kitchen);
    $titles = fn (): int => DB::table('alerts')->where('user_id', $this->ann->id)->where('title', 'Is your Property Card still right?')->count();
    $this->artisan('records:yearly');
    expect($titles())->toBe(0);
    $this->travel(13)->months();
    $this->artisan('records:yearly');
    $this->artisan('records:yearly');
    expect($titles())->toBe(1);
    $this->actingAs($this->ann)->get("/property-card/{$this->card}")->assertInertia(fn ($page) => $page->where('isOld', true));
    $this->post("/property-card/{$this->card}/review");
    $this->get("/property-card/{$this->card}")->assertInertia(fn ($page) => $page->where('isOld', false));
    $this->artisan('records:yearly');
    expect($titles())->toBe(1);
});
