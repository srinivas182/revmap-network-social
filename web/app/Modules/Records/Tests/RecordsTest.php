<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Records\OnAccountErased;
use App\Modules\Records\OnCardDropped;
use App\Modules\Records\Photo;
use App\Modules\Records\Record;
use App\Modules\Records\Thing;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    app(Features::class)->change('module.records', Audience::Everyone, 'test');
    [$this->ann, $this->bob] = User::factory()->count(2)->create()->all();
    $this->actingAs($this->ann);
    $this->start = function (array $with = []): Record {
        $this->post('/property-card', ['street_number' => '5', 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'category' => 'House', 'beds' => 3, 'baths' => 2, ...$with])->assertSessionHasNoErrors();

        $card = DB::table('property_cards')->where('user_id', $this->ann->id)->value('id');
        $this->get("/property-card/{$card}")->assertOk();

        return Record::query()->where('card_id', $card)->firstOrFail();
    };
    $this->shot = fn (Record $of, ?int $room = null, string $kind = 'photo', ?UploadedFile $file = null): array => $this->postJson("/property-card/{$of->card_id}/photos", ['key' => (string) Str::uuid(), 'kind' => $kind, 'room' => $room, 'photo' => $file ?? UploadedFile::fake()->image('a.jpg', 900, 600)])->assertOk()->json('photo');
});

it('makes a card with the rooms in it, and only once for one address', function (): void {
    $home = ($this->start)();
    expect($home->rooms->map->title()->all())->toBe(['Entrance', 'Living', 'Kitchen', 'Dining', 'Primary bedroom', 'Bedroom 2', 'Bedroom 3', 'Bathroom', 'Bathroom 2', 'Laundry']);
    ($this->start)(['street' => 'example  street']);
    expect(DB::table('property_cards')->where('user_id', $this->ann->id)->count())->toBe(1);
    $this->get('/property-card')->assertInertia(fn ($page) => $page->component('records/homes')->has('homes', 1)->where('homes.0.rooms', 10)->where('homes.0.done', 0));
});

it('is not there while it is switched off', function (): void {
    app(Features::class)->change('module.records', Audience::Off, 'test');
    $this->get('/property-card')->assertNotFound();
});

it('saves one fact at a time and knows what is missing', function (): void {
    $home = ($this->start)();
    $room = $home->rooms->firstWhere('kind', 'Kitchen');
    $at = "/property-card/{$home->card_id}/rooms/{$room->id}";
    $this->put($at, ['long_m' => 5.4])->assertSessionHasNoErrors();
    $this->put($at, ['wide_m' => 4.2, 'floor' => 'Cork, from 1970'])->assertSessionHasNoErrors();
    $this->put($at, ['long_m' => 900])->assertSessionHasErrors('long_m');
    $this->put($at, ['window_locks' => false, 'extras' => [['name' => 'Skirting', 'value' => 'Oak']]])->assertSessionHasNoErrors();
    ($this->shot)($home, $room->id);
    $this->get($at)->assertInertia(fn ($page) => $page->component('records/room')->where('room.area', 22.7)->where('room.floor', 'Cork, from 1970')->where('room.window_locks', false)->where('room.done', 85)->where('room.missing', ['the walls'])->where('hasBench', true)->has('photos', 1));
});

it('keeps photos encrypted and for the owner alone', function (): void {
    $home = ($this->start)();
    $shot = ($this->shot)($home, $home->rooms[0]->id);
    $photo = Photo::query()->sole();
    expect(Storage::disk('local')->get($photo->path))->not->toContain('WEBP')->and($photo->bytes())->toContain('WEBP')->and(strlen($photo->bytes(true)))->toBeLessThan(strlen($photo->bytes()));
    $this->get("/property-card/photos/{$shot['key']}")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $admin = User::factory()->create(['is_staff' => true]);
    foreach ([$this->bob, $admin] as $other) {
        $this->actingAs($other);
        $room = $home->rooms[0]->id;
        $this->get("/property-card/{$home->card_id}")->assertNotFound();
        $this->get("/property-card/{$home->card_id}/rooms/{$room}")->assertNotFound();
        $this->put("/property-card/{$home->card_id}/rooms/{$room}", ['floor' => 'Carpet'])->assertNotFound();
        $this->get("/property-card/photos/{$shot['key']}")->assertNotFound();
        $this->deleteJson("/property-card/photos/{$shot['key']}")->assertNotFound();
        $this->postJson("/property-card/{$home->card_id}/label", ['photo' => UploadedFile::fake()->image('l.jpg')])->assertNotFound();
        $this->delete("/property-card/{$home->card_id}")->assertNotFound();
    }
    $this->actingAs($this->ann)->deleteJson("/property-card/photos/{$shot['key']}")->assertOk();
    expect(Storage::disk('local')->allFiles('home-records'))->toBe([]);
});

it('does not take a room or a photo of another home', function (): void {
    $home = ($this->start)();
    $bobs = User::factory()->create();
    $this->actingAs($bobs)->post('/property-card', ['street_number' => '8', 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'category' => 'House']);
    $card = (int) DB::table('property_cards')->where('user_id', $bobs->id)->value('id');
    $this->get("/property-card/{$card}")->assertOk();
    $foreign = $home->rooms[0]->id;
    $this->postJson("/property-card/{$card}/photos", ['key' => (string) Str::uuid(), 'room' => $foreign, 'photo' => UploadedFile::fake()->image('a.jpg')])->assertNotFound();
    $this->post("/property-card/{$card}/things", ['name' => 'Oven', 'stays' => true, 'room_id' => $foreign])->assertSessionHasErrors('room_id');
    $this->get("/property-card/{$card}/rooms/{$foreign}")->assertNotFound();
});

it('keeps an appliance with price, serial number and receipt, encrypted', function (): void {
    $home = ($this->start)();
    $room = $home->rooms[2]->id;
    $photo = ($this->shot)($home, $room);
    $receipt = ($this->shot)($home, null, 'receipt', UploadedFile::fake()->createWithContent('My receipt.pdf', "%PDF-1.4\n%%EOF"));
    $base = "/property-card/{$home->card_id}/things";
    $this->post($base, ['name' => 'Oven', 'brand' => 'Sample', 'room_id' => $room, 'serial' => 'SN-777', 'paid' => '1890.50', 'bought_on' => '2024-03', 'stays' => true, 'photo_id' => $photo['id'], 'spot_x' => 20, 'spot_y' => 40, 'receipt_id' => $receipt['id']])->assertSessionHasNoErrors();
    $raw = (array) DB::table('record_things')->first();
    expect(json_encode($raw))->not->toContain('SN-777')->not->toContain('1890')->and(Thing::query()->sole()->serial)->toBe('SN-777');
    $this->get("/property-card/{$home->card_id}")->assertInertia(fn ($page) => $page->where('totals.things', 1)->where('totals.paid', 1890.5)->where('totals.receipts', 1));
    $this->get("/property-card/photos/{$receipt['key']}")->assertOk()->assertHeader('Content-Disposition', "attachment; filename=receipt.pdf; filename*=utf-8''My%20receipt.pdf");
    // A PDF is no photo of a room.
    $this->postJson("/property-card/{$home->card_id}/photos", ['key' => (string) Str::uuid(), 'kind' => 'photo', 'photo' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF")])->assertUnprocessable();
    $this->post($base, ['name' => 'Oven', 'stays' => true, 'bought_on' => now()->addYear()->format('Y-m')])->assertSessionHasErrors('bought_on');
    $this->delete($base.'/'.Thing::query()->sole()->id);
    expect(Thing::query()->count())->toBe(0)->and(Photo::query()->pluck('kind')->all())->toBe(['photo']);
});

it('reads a label and never keeps a serial number from it', function (): void {
    $home = ($this->start)();
    $desk = Mockery::mock(AiDesk::class);
    app()->instance(AiDesk::class, $desk);
    $desk->shouldReceive('free')->once()->withArgs(fn ($task, $rules, $facts, $words, $pictures): bool => $facts === 'Read this label.' && count($pictures) === 1)->andReturn('```json {"name":"Dishwasher","brand":"Sample & Co","model":"FD 9912 004417","power":"Steam"} ```');
    $desk->shouldReceive('free')->once()->andReturn('{"name":"Oven","brand":"Sample","model":"SB-60 X","power":"Electric"}');
    $desk->shouldReceive('free')->once()->andReturnNull();
    $send = fn () => $this->postJson("/property-card/{$home->card_id}/label", ['photo' => UploadedFile::fake()->image('l.jpg', 800, 500)])->assertOk();
    $send()->assertJson(['found' => true, 'name' => 'Dishwasher', 'brand' => 'Sample & Co', 'model' => '', 'power' => '']);
    $send()->assertJson(['model' => 'SB-60 X', 'power' => 'Electric']);
    $send()->assertJson(['found' => false]);
    expect(Photo::query()->count())->toBe(0);
});

it('copies a room without its photos, and removes one with them', function (): void {
    $home = ($this->start)();
    $room = $home->rooms->firstWhere('name', 'Bedroom 2');
    $room->update(['long_m' => 3.5, 'wide_m' => 3, 'notes' => 'private']);
    ($this->shot)($home, $room->id);
    $this->post("/property-card/{$home->card_id}/rooms/{$room->id}/copy")->assertRedirect();
    $copy = $home->rooms()->reorder('id', 'desc')->first();
    expect($copy->name)->toBe('Bedroom 3')->and($copy->area())->toBe(10.5)->and($copy->notes)->toBeNull();
    $this->delete("/property-card/{$home->card_id}/rooms/{$room->id}");
    expect(Photo::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('home-records'))->toBe([]);
});

it('saves the facts of the home and refuses a wrong price range', function (): void {
    $home = ($this->start)();
    $at = "/property-card/{$home->card_id}";
    $this->put($at, ['land_m2' => 640, 'hot_water' => 'Solar', 'features' => ['Low maintenance garden']])->assertSessionHasNoErrors();
    $this->put($at, ['price_from' => 800000, 'price_to' => 700000])->assertSessionHasErrors('price_to');
    $this->put($at, ['features' => ['Made up']])->assertSessionHasErrors();
    $this->get($at)->assertInertia(fn ($page) => $page->where('home.facts.land_m2', 640)->where('about.hot_water', 'Solar')->where('about.features', ['Low maintenance garden']));
});

it('takes every file away with the card and with the account', function (): void {
    $home = ($this->start)();
    ($this->shot)($home, $home->rooms[0]->id);
    $this->delete("/property-card/{$home->card_id}")->assertRedirect('/property-card');
    $event = DB::table('event_log')->where('name', 'card.dropped')->first();
    expect(Record::query()->count())->toBe(0)->and($event)->not->toBeNull();
    app(OnCardDropped::class)->handle(new RecordedEvent(['name' => 'card.dropped', 'payload' => ['user_id' => $this->ann->id, 'card_id' => $home->card_id]]));
    expect(Storage::disk('local')->allFiles('home-records'))->toBe([]);
    $again = ($this->start)();
    ($this->shot)($again, $again->rooms[0]->id);
    app(OnAccountErased::class)->handle(new RecordedEvent(['name' => 'account.erased', 'payload' => ['user_id' => $this->ann->id]]));
    expect(Record::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('home-records'))->toBe([]);
});

it('does not let a home go that is part of a sale', function (): void {
    $home = ($this->start)();
    DB::table('card_proofs')->insert(['card_id' => $home->card_id, 'user_id' => $this->ann->id, 'relation' => 'owner', 'files' => '[]', 'signed_words' => 'I own it', 'signed_by' => 'Ann', 'status' => 'waiting', 'created_at' => now()]);
    $this->delete("/property-card/{$home->card_id}")->assertStatus(409);
    expect(Record::query()->count())->toBe(1);
});
