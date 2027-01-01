<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Feeds\Contracts\SoldlyDoor;
use App\Modules\Listings\Contracts\HomeFeatures;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Records\Arrival;
use App\Modules\Records\Gift;
use App\Modules\Records\Photo;
use App\Modules\Records\Record;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    foreach (['module.records', 'records.soldly', 'module.tools', 'tools.checks'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $this->letters = [];
    $mail = Mockery::mock(Messenger::class)->shouldIgnoreMissing();
    $mail->shouldReceive('canEmail')->andReturnTrue();
    $mail->shouldReceive('email')->andReturnUsing(function (string $to, Letter $letter): void {
        $this->letters[] = [$to, $letter];
    });
    app()->instance(Messenger::class, $mail);
    $this->agent = User::factory()->create(['name' => 'Alex Agent']);
    app(People::class)->add($this->agent, Role::Agent, Agency::query()->create(['name' => 'North', 'owner_id' => $this->agent->id]), 'active');
    $this->ann = User::factory()->create(['name' => 'Ann Owner', 'email' => 'ann@example.test']);
    $this->address = ['street_number' => '5', 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'category' => 'House', 'beds' => 3, 'baths' => 2];
    $this->start = function (): Record {
        $this->actingAs($this->agent)->post('/property-card', [...$this->address, 'owner_name' => 'Ann Owner', 'owner_email' => 'Ann@example.test', 'said_yes' => true])->assertSessionHasNoErrors();
        $record = Record::query()->latest('id')->firstOrFail();
        $this->postJson("/property-card/{$record->card_id}/photos", ['key' => (string) Str::uuid(), 'room' => $record->rooms[0]->id, 'photo' => UploadedFile::fake()->image('a.jpg', 900, 600)])->assertOk();

        return $record;
    };
    $this->link = function (Record $record): string {
        $this->actingAs($this->agent)->post("/property-card/{$record->card_id}/send")->assertSessionHasNoErrors();

        return (string) parse_url((string) end($this->letters)[1]->link, PHP_URL_PATH);
    };
});

it('lets an agent start a card, and gives it to the owner alone after the yes', function (): void {
    $record = ($this->start)();
    $old = Storage::disk('local')->allFiles("home-records/{$this->agent->id}");
    $link = ($this->link)($record);
    expect($this->letters[0][0])->toBe('ann@example.test')->and(json_encode(DB::table('record_gifts')->first()))->not->toContain(Str::afterLast($link, '/'));
    // Another person with the link sees no address.
    $this->actingAs(User::factory()->create())->get($link)->assertInertia(fn ($page) => $page->where('isMine', false)->where('address', null));
    $this->post($link, ['yes' => true])->assertForbidden();

    $this->actingAs($this->ann)->get($link)->assertInertia(fn ($page) => $page->component('records/take')->where('isMine', true)->where('address', '5 Example Street, Lara VIC 3212')->where('from', 'Alex Agent')->where('photos', 1));
    $this->post($link, ['yes' => true])->assertRedirect("/property-card/{$record->card_id}");
    $this->get("/property-card/{$record->card_id}")->assertOk()->assertInertia(fn ($page) => $page->where('gift', null)->where('totals.photos', 1));
    $photo = Photo::query()->sole();
    $this->get("/property-card/photos/{$photo->key}")->assertOk();
    expect($photo->path)->toStartWith("home-records/{$this->ann->id}/")->and($old)->toHaveCount(2)->and(Storage::disk('local')->allFiles("home-records/{$this->agent->id}"))->toBe([])->and($record->refresh()->agent_id)->toBe($this->agent->id)->and(Gift::query()->count())->toBe(0);
    // The agent sees nothing of it any more.
    $this->actingAs($this->agent)->get("/property-card/{$record->card_id}")->assertNotFound();
    $this->get("/property-card/photos/{$photo->key}")->assertNotFound();
    expect(DB::table('alerts')->where('user_id', $this->agent->id)->value('title'))->toBe('Ann Owner took the Property Card');
    $this->actingAs($this->ann)->get($link)->assertStatus(410);
});

it('shows a card that waits inside SRE, only to the owner and only after it was sent', function (): void {
    $record = ($this->start)();
    $gift = Gift::query()->sole();
    $this->actingAs($this->ann)->get('/property-card')->assertInertia(fn ($page) => $page->where('waiting', []));
    $this->get("/property-card/take/{$gift->id}")->assertStatus(410);
    ($this->link)($record);
    $this->actingAs(User::factory()->create())->get("/property-card/take/{$gift->id}")->assertStatus(410);
    $this->actingAs($this->ann)->get('/property-card')->assertInertia(fn ($page) => $page->where('waiting.0.from', 'Alex Agent'));
    $this->get("/property-card/take/{$gift->id}")->assertInertia(fn ($page) => $page->where('isMine', true));
    $this->post("/property-card/take/{$gift->id}", ['yes' => true])->assertRedirect("/property-card/{$record->card_id}");
});

it('deletes everything when the owner says no, and when they never answer', function (): void {
    $link = ($this->link)(($this->start)());
    $this->actingAs($this->ann)->post($link, ['yes' => false])->assertRedirect('/dashboard');
    expect(Record::query()->count())->toBe(0)->and(DB::table('property_cards')->count())->toBe(0);
    ($this->start)();
    $this->travel(Gift::DAYS - 1)->days();
    $this->artisan('records:tidy');
    expect(Record::query()->count())->toBe(1);
    $this->travel(2)->days();
    $this->artisan('records:tidy');
    expect(Record::query()->count())->toBe(0);
});

it('needs the yes of the owner first, and an agent', function (): void {
    $sent = [...$this->address, 'owner_name' => 'Ann', 'owner_email' => 'ann@example.test'];
    $this->actingAs($this->agent)->post('/property-card', $sent)->assertSessionHasErrors('said_yes');
    $this->actingAs($this->ann)->post('/property-card', [...$sent, 'said_yes' => true])->assertForbidden();
    expect(DB::table('property_cards')->count())->toBe(0);
});

it('keeps a card for an owner out of the sales of the agent', function (): void {
    app(Features::class)->change('module.sellers', Audience::Everyone, 'test');
    $record = ($this->start)();
    app(People::class)->add($this->agent, Role::Seller, null, 'active');
    $this->actingAs($this->agent)->get("/sell/cards/{$record->card_id}")->assertNotFound();
});

it('lets the owner choose and change their agent, and tells nobody', function (): void {
    $this->actingAs($this->ann)->post('/property-card', $this->address);
    $card = (int) DB::table('property_cards')->value('id');
    $this->getJson('/property-card/agents?find=Alex')->assertOk()->assertJsonPath('agents.0.name', 'Alex Agent');
    $this->put("/property-card/{$card}/agent", ['agent' => $this->agent->id])->assertSessionHasNoErrors();
    $this->get("/property-card/{$card}")->assertInertia(fn ($page) => $page->where('agent.name', 'Alex Agent'));
    $this->put("/property-card/{$card}/agent", ['agent' => $this->ann->id])->assertNotFound();
    $this->put("/property-card/{$card}/agent", ['agent' => null]);
    $this->get("/property-card/{$card}")->assertInertia(fn ($page) => $page->where('agent', null));
    expect(DB::table('alerts')->where('user_id', $this->agent->id)->count())->toBe(0);
});

it('puts the own home beside the others, for the owner alone', function (): void {
    $this->actingAs($this->ann)->post('/property-card', $this->address);
    $card = (int) DB::table('property_cards')->value('id');
    $this->get("/property-card/{$card}");
    Record::query()->sole()->rooms()->where('kind', 'Kitchen')->update(['long_m' => 5, 'wide_m' => 4]);
    $this->get('/my-homes')->assertInertia(fn ($page) => $page->has('own', 1));
    $to = $this->post("/my-homes/own/{$card}")->assertRedirect()->headers->get('Location');
    $this->post("/my-homes/own/{$card}")->assertRedirect($to);
    $this->get('/my-homes')->assertInertia(fn ($page) => $page->has('own', 0)->where('homes.0.card.isOwn', true));
    $this->get('/compare')->assertInertia(fn ($page) => $page->where('rows.0.home.isOwn', true)->where('rows.0.home.beds', 3)->where('rows.0.home.rooms.0.name', 'Kitchen')->where('rows.0.home.rooms.0.area', 20));
    $this->actingAs($this->agent)->post("/my-homes/own/{$card}")->assertNotFound();
    $this->get((string) parse_url((string) $to, PHP_URL_PATH))->assertNotFound();
    // The card goes, and this goes with it.
    $this->actingAs($this->ann)->delete("/property-card/{$card}");
    expect(DB::table('seen_homes')->count())->toBe(0);
});

it('starts a commercial place with its own rooms and features', function (): void {
    $this->actingAs($this->ann)->post('/property-card', [...$this->address, 'category' => 'Offices'])->assertSessionHasNoErrors();
    $card = (int) DB::table('property_cards')->value('id');
    $this->get("/property-card/{$card}")->assertInertia(fn ($page) => $page->where('rooms.1.title', 'Office')->where('features.6.label', 'Commercial'));
    $this->put("/property-card/{$card}", ['features' => ['Loading docks']])->assertSessionHasNoErrors();
    expect(array_column(HomeFeatures::groups(false), 'label'))->not->toContain('Commercial')->and(HomeFeatures::groups()[6]['items'])->toHaveCount(9);
});

it('takes a card from Soldly only with the right key, and only for the seller who signs in', function (): void {
    $door = Mockery::mock(SoldlyDoor::class);
    $door->shouldReceive('read')->andReturnUsing(fn (string $body, string $signature): ?array => $signature === 'good' ? json_decode($body, true) : null);
    app()->instance(SoldlyDoor::class, $door);
    $sent = ['id' => 'card-9', 'email' => 'Ann@example.test', 'agreed_at' => now()->toIso8601String(), 'home' => $this->address + ['house_m2' => 180], 'rooms' => [['kind' => 'Kitchen', 'long_m' => 5, 'wide_m' => 4, 'floor' => 'Timber'], ['kind' => 'Living']], 'things' => [['room' => 0, 'name' => 'Oven', 'serial' => 'SN-5', 'paid' => 900, 'stays' => true]]];
    $this->postJson('/soldly/cards', $sent, ['Soldly-Signature' => 'bad'])->assertUnauthorized();
    // An office, with own lines of a room.
    $this->postJson('/soldly/cards', [...$sent, 'id' => 'card-8', 'email' => 'shop@example.test', 'home' => ['category' => 'Offices'] + $sent['home'], 'rooms' => [['kind' => 'Office', 'extras' => [['name' => 'Desk places', 'value' => '12']]]], 'things' => []], ['Soldly-Signature' => 'good'])->assertCreated();
    expect(Arrival::query()->where('remote_id', 'card-8')->sole()->payload['rooms'][0]['extras'][0]['value'])->toBe('12');
    Arrival::query()->get()->each->delete();
    $this->postJson('/soldly/cards', [...$sent, 'home' => []], ['Soldly-Signature' => 'good'])->assertUnprocessable();
    $answer = $this->postJson('/soldly/cards', $sent, ['Soldly-Signature' => 'good'])->assertCreated()->json();
    $photo = base64_encode((string) UploadedFile::fake()->image('a.jpg', 900, 600)->get());
    $this->postJson("/soldly/cards/{$answer['id']}/photos", ['room' => 0, 'photo' => $photo], ['Soldly-Signature' => 'bad'])->assertUnauthorized();
    $this->postJson("/soldly/cards/{$answer['id']}/photos", ['room' => 0, 'photo' => $photo], ['Soldly-Signature' => 'good'])->assertOk();
    $this->postJson("/soldly/cards/{$answer['id']}/photos", ['room' => 0, 'photo' => 'no picture'], ['Soldly-Signature' => 'good'])->assertUnprocessable();
    expect(json_encode(DB::table('record_arrivals')->first()))->not->toContain('SN-5')->not->toContain('Example Street')->and(DB::table('property_cards')->count())->toBe(0);

    $link = (string) parse_url($answer['link'], PHP_URL_PATH);
    $this->get($link)->assertRedirect('/login');
    $this->actingAs($this->agent)->get($link)->assertInertia(fn ($page) => $page->where('isMine', false)->where('address', null));
    $this->post($link, ['yes' => true])->assertForbidden();
    $this->actingAs($this->ann)->post($link, ['yes' => true])->assertRedirect();
    $record = Record::query()->sole();
    expect($record->rooms->pluck('floor')->all())->toBe(['Timber', null])->and($record->things->sole()->serial)->toBe('SN-5')->and($record->photos->sole()->room_id)->toBe($record->rooms[0]->id)->and($record->house_m2)->toBe(180)->and(Arrival::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('home-records/arrivals'))->toBe([]);
});
