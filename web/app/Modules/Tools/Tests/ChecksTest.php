<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Tools\CheckPhoto;
use App\Modules\Tools\HomeCheck;
use App\Modules\Tools\OnAccountErased;
use App\Modules\Tools\SeenHome;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    foreach (['module.tools', 'tools.checks', 'site.public', 'search.site', 'leads.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $agent = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'North', 'owner_id' => $agent->id]);
    app(People::class)->add($agent, Role::Agent, $agency, 'active');
    $this->agent = $agent;
    [$this->ben, $this->ana, $this->stranger] = User::factory()->count(3)->create()->all();
    $this->homes = array_map(fn (int $number): Listing => app(Listings::class)->save(new Listing(['agency_id' => $agency->id, 'agent_id' => $agent->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => (string) $number, 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 600000 + $number * 1000, 'beds' => 3, 'published_at' => now()], null), [1, 2]);
    $this->keep = fn (array $with = [], int $at = 0) => $this->putJson("/home-check/{$this->homes[$at]->id}", ['version' => 10, 'items' => ['noise' => ['mark' => 2, 'note' => 'Trucks'], 'kitchen' => ['mark' => 4], 'roof' => ['mark' => 'okay'], 'pool' => ['mark' => 'none'], 'made-up' => ['mark' => 4]], 'stars' => 4, 'verdict' => 'maybe', 'price' => 'high', 'words' => 'Nice light', 'is_shown' => true, ...$with]);
});

it('keeps a check, saves the home, and never lets an old save win', function (): void {
    $this->actingAs($this->ben);
    ($this->keep)()->assertOk();
    $check = HomeCheck::query()->sole();
    expect(array_keys($check->items))->toEqualCanonicalizing(['noise', 'kitchen', 'roof', 'pool'])->and($check->items['roof']['mark'])->toBe(3)->and(DB::table('saved_homes')->where('listing_id', $this->homes[0]->id)->count())->toBe(1);
    ($this->keep)(['version' => 5, 'words' => 'old'])->assertJson(['version' => 10]);
    expect($check->refresh()->words)->toBe('Nice light');
    ($this->keep)(['version' => 11, 'words' => 'new']);
    expect($check->refresh()->words)->toBe('new')->and(DB::table('saved_homes')->count())->toBe(1);
    $this->get("/home-check/{$this->homes[0]->id}")->assertInertia(fn ($page) => $page->where('check.items.noise.mark', 2)->where('check.stars', 4));
});

it('shows a check only to people in the same folder, and only when its writer agrees', function (): void {
    $this->actingAs($this->ben);
    ($this->keep)();
    $key = (string) str()->uuid();
    $photo = fn () => $this->postJson("/home-check/{$this->homes[0]->id}/photos", ['key' => $key, 'item' => 'noise', 'photo' => UploadedFile::fake()->image('a.jpg', 900, 600)]);
    $photo()->assertOk();
    $photo()->assertOk();
    expect(CheckPhoto::query()->count())->toBe(1);
    $folder = DB::table('saved_folders')->where('user_id', $this->ben->id)->first();
    $this->actingAs($this->ana)->get("/home-check/photos/{$key}")->assertNotFound();
    $this->get("/saved/join/{$folder->token}");
    $this->get("/home-check/photos/{$key}")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get("/home-check/{$this->homes[0]->id}")->assertInertia(fn ($page) => $page->has('others', 1)->where('others.0.score', 3)->where('others.0.bad', ['Street']));
    $this->deleteJson("/home-check/photos/{$key}")->assertNotFound();
    $this->actingAs($this->ben);
    ($this->keep)(['version' => 12, 'is_shown' => false]);
    $this->actingAs($this->ana)->get("/home-check/{$this->homes[0]->id}")->assertInertia(fn ($page) => $page->has('others', 0));
    $this->get("/home-check/photos/{$key}")->assertNotFound();
    $this->actingAs($this->ben)->deleteJson("/home-check/photos/{$key}")->assertOk();
    expect(Storage::disk('local')->allFiles('home-checks'))->toBe([]);
});

it('sends the agent only what the buyer chose, after a yes', function (): void {
    $this->actingAs($this->ben);
    $tell = fn (array $with) => $this->postJson("/home-check/{$this->homes[0]->id}/tell", ['words' => 'Can I come again?', 'asks' => ['noise'], ...$with]);
    ($this->keep)();
    $tell([])->assertUnprocessable();
    expect(Lead::query()->count())->toBe(0);
    $tell(['agree' => true])->assertOk();
    $lead = Lead::query()->sole();
    $said = implode(' ', DB::table('lead_events')->pluck('words')->all()).$lead->message;
    expect($said)->toContain('Can I come again?')->toContain('How loud is the street')->not->toContain('Trucks')->not->toContain('Nice light');
});

it('puts homes beside each other, and nobody else sees them', function (): void {
    $this->actingAs($this->ben);
    ($this->keep)();
    ($this->keep)([], 1);
    $this->get("/compare?homes={$this->homes[1]->id},{$this->homes[0]->id}")->assertInertia(fn ($page) => $page->has('rows', 2)->where('rows.0.at', (string) $this->homes[1]->id)->where('rows.0.mine.score', 3));
    $this->actingAs($this->stranger)->get("/compare?homes={$this->homes[0]->id}")->assertInertia(fn ($page) => $page->has('rows', 0));
});

it('keeps a home that is not on SRE, in a folder that others can share', function (): void {
    $add = fn (array $with = []) => $this->post('/my-homes', ['street_number' => '14', 'street' => 'Station Street', 'suburb' => 'Belmont', 'state' => 'VIC', 'postcode' => '3216', 'link' => 'https://example.com/home/1', 'name' => 'Weekend', ...$with]);
    $this->actingAs($this->ben);
    $add(['link' => 'javascript:alert(1)'])->assertSessionHasErrors('link');
    $add(['suburb' => ''])->assertSessionHasErrors('suburb');
    $home = fn () => SeenHome::query()->sole();
    $add()->assertRedirect("/home-check/s{$home()->id}");
    // The same home in other words is the same home.
    $add(['street' => 'Station St'])->assertRedirect("/home-check/s{$home()->id}");
    $at = "s{$home()->id}";
    $this->putJson("/home-check/{$at}", ['version' => 3, 'items' => ['damp' => ['mark' => 1, 'note' => 'Wet wall'], 'home' => ['mark' => 5], 'room-1' => ['mark' => 4, 'name' => 'Sun room'], 'room-99x' => ['mark' => 5]], 'is_shown' => true])->assertOk();
    $check = HomeCheck::query()->sole();
    expect($check->seen_id)->toBe($home()->id)->and($check->listing_id)->toBeNull()->and($check->score())->toBe(2.4)->and(array_keys($check->items))->toEqualCanonicalizing(['damp', 'home', 'room-1']);
    $key = (string) str()->uuid();
    $this->postJson("/home-check/{$at}/photos", ['key' => $key, 'item' => 'front', 'photo' => UploadedFile::fake()->image('a.jpg', 900, 600)])->assertOk();
    $this->postJson("/home-check/{$at}/photos", ['key' => (string) str()->uuid(), 'item' => 'nonsense', 'photo' => UploadedFile::fake()->image('a.jpg', 900, 600)])->assertUnprocessable();
    $this->get('/my-homes')->assertInertia(fn ($page) => $page->has('homes', 1)->where('homes.0.isHere', false)->where('homes.0.score', 2.4)->where('homes.0.card.photos.0', "/home-check/photos/{$key}"));
    // There is no agent on SRE to tell.
    $this->postJson("/home-check/{$at}/tell", ['agree' => true])->assertNotFound();

    $this->actingAs($this->ana)->get("/home-check/{$at}")->assertNotFound();
    $this->putJson("/home-check/{$at}", ['version' => 1, 'items' => [], 'is_shown' => true])->assertNotFound();
    $this->get("/home-check/photos/{$key}")->assertNotFound();
    $folder = DB::table('saved_folders')->where('name', 'Weekend')->first();
    $this->get("/saved/join/{$folder->token}");
    $this->get("/home-check/{$at}")->assertOk()->assertInertia(fn ($page) => $page->has('others', 1)->where('others.0.bad', ['Water'])->where('own.mine', false));
    $this->get("/home-check/photos/{$key}")->assertOk();
    $this->get("/saved/folders/{$folder->id}")->assertInertia(fn ($page) => $page->has('elsewhere', 1)->where('elsewhere.0.by', $this->ben->firstName()));
    $this->putJson("/home-check/{$at}", ['version' => 1, 'items' => ['damp' => ['mark' => 4]], 'is_shown' => true])->assertOk();
    // Only who added it changes or removes it. Then the marks and photos of both go.
    $this->put("/my-homes/{$home()->id}", ['price' => '1'])->assertNotFound();
    $this->delete("/my-homes/{$home()->id}")->assertNotFound();
    $this->actingAs($this->ben)->put("/my-homes/{$home()->id}", ['price' => '$700,000', 'beds' => 3, 'folder' => $folder->id])->assertSessionHasNoErrors();
    expect($home()->beds)->toBe(3);
    $this->delete("/my-homes/{$home()->id}")->assertRedirect('/my-homes');
    expect(HomeCheck::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('home-checks'))->toBe([]);
});

it('opens the home on SRE when the typed address is here', function (): void {
    $this->homes[0]->forceFill(['show_address' => true])->saveQuietly();
    $this->actingAs($this->ben)->post('/my-homes', ['street_number' => '1', 'street' => 'Example St', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212'])->assertRedirect("/home-check/{$this->homes[0]->id}");
    expect(SeenHome::query()->count())->toBe(0);
});

it('compares homes from here and from elsewhere by what matters', function (): void {
    $this->actingAs($this->ben);
    ($this->keep)();
    $this->post('/my-homes', ['street_number' => '14', 'street' => 'Station Street', 'suburb' => 'Belmont', 'state' => 'VIC', 'postcode' => '3216']);
    $at = 's'.SeenHome::query()->sole()->id;
    $this->putJson("/home-check/{$at}", ['version' => 3, 'items' => ['light' => ['mark' => 5], 'noise' => ['mark' => 4], 'next' => ['mark' => 2]], 'is_shown' => true]);
    $this->get("/compare?homes={$at},{$this->homes[0]->id}")->assertInertia(fn ($page) => $page->has('rows', 2)->where('rows.0.at', $at)->where('rows.0.mine.tastes.sun', 5)->where('rows.0.mine.tastes.quiet', 3.2)->where('rows.1.mine.tastes.sun', null));
    $this->actingAs($this->stranger)->get("/compare?homes={$at}")->assertInertia(fn ($page) => $page->has('rows', 0));
});

it('sorts what somebody says into marks, and keeps nothing by itself', function (): void {
    $this->actingAs($this->ben);
    $marks = fn (string $words): array => collect($this->postJson("/home-check/{$this->homes[0]->id}/hear", ['words' => $words])->assertOk()->json('marks'))->pluck('mark', 'key')->all();
    expect($marks('Fences look strong, easy to park, a bit close to the neighbours.'))->toBe(['fences' => 4, 'parking' => 4, 'privacy' => 2])
        ->and($marks('The kitchen is brand new but the street is very loud and no cracks'))->toBe(['kitchen' => 5, 'noise' => 1, 'cracks' => 4])
        ->and($marks('The bathroom is not bad, windows are stuck'))->toBe(['bathrooms' => 3, 'windows' => 2])
        ->and($marks('Hello, my name is Ben'))->toBe([])
        ->and(HomeCheck::query()->count())->toBe(0);
    $this->postJson("/home-check/{$this->homes[0]->id}/hear", ['words' => ''])->assertUnprocessable();
});

it('takes what AI found, and never a thing that is not on our list', function (): void {
    $desk = Mockery::mock(AiDesk::class);
    $desk->shouldReceive('free')->once()->withArgs(fn (Task $task, string $rules, string $facts): bool => $task === Task::HomeTalk && ! str_contains($facts, 'Example Street'))->andReturn('Here: {"kitchen": {"mark": 5, "note": "<b>new</b>"}, "price": {"mark": 1}, "roof": {"mark": 9}}');
    app()->instance(AiDesk::class, $desk);
    $this->actingAs($this->ben)->postJson("/home-check/{$this->homes[0]->id}/hear", ['words' => 'Lovely cooking place'])->assertExactJson(['marks' => [['key' => 'kitchen', 'name' => 'Kitchen', 'mark' => 5, 'note' => 'new']]]);
});

it('takes the homes and photos of somebody who closes the account', function (): void {
    $this->actingAs($this->ben)->post('/my-homes', ['street_number' => '14', 'street' => 'Station Street', 'suburb' => 'Belmont', 'state' => 'VIC', 'postcode' => '3216']);
    $at = 's'.SeenHome::query()->sole()->id;
    $this->postJson("/home-check/{$at}/photos", ['key' => (string) str()->uuid(), 'item' => 'front', 'photo' => UploadedFile::fake()->image('a.jpg', 900, 600)])->assertOk();
    (new OnAccountErased)->handle(new RecordedEvent(['name' => 'account.erased', 'payload' => ['user_id' => $this->ben->id]]));
    expect(SeenHome::query()->count())->toBe(0)->and(HomeCheck::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('home-checks'))->toBe([]);
});
