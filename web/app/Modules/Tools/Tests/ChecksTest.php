<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Tools\CheckPhoto;
use App\Modules\Tools\HomeCheck;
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
    $this->keep = fn (array $with = [], int $at = 0) => $this->putJson("/home-check/{$this->homes[$at]->id}", ['version' => 10, 'items' => ['noise' => ['mark' => 'bad', 'note' => 'Trucks'], 'kitchen' => ['mark' => 'good'], 'roof' => ['mark' => 'okay'], 'made-up' => ['mark' => 'good']], 'stars' => 4, 'verdict' => 'maybe', 'price' => 'high', 'words' => 'Nice light', 'is_shown' => true, ...$with]);
});

it('keeps a check, saves the home, and never lets an old save win', function (): void {
    $this->actingAs($this->ben);
    ($this->keep)()->assertOk();
    $check = HomeCheck::query()->sole();
    expect(array_keys($check->items))->toEqualCanonicalizing(['noise', 'kitchen', 'roof'])->and(DB::table('saved_homes')->where('listing_id', $this->homes[0]->id)->count())->toBe(1);
    ($this->keep)(['version' => 5, 'words' => 'old'])->assertJson(['version' => 10]);
    expect($check->refresh()->words)->toBe('Nice light');
    ($this->keep)(['version' => 11, 'words' => 'new']);
    expect($check->refresh()->words)->toBe('new')->and(DB::table('saved_homes')->count())->toBe(1);
    $this->get("/home-check/{$this->homes[0]->id}")->assertInertia(fn ($page) => $page->where('check.items.noise.mark', 'bad')->where('check.stars', 4));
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
    $this->get("/home-check/{$this->homes[0]->id}")->assertInertia(fn ($page) => $page->has('others', 1)->where('others.0.score', 50)->where('others.0.bad', ['Noise']));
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
    $this->get("/compare?homes={$this->homes[1]->id},{$this->homes[0]->id}")->assertInertia(fn ($page) => $page->has('rows', 2)->where('rows.0.home.id', $this->homes[1]->id)->where('rows.0.mine.score', 50)->where('rows.0.duty', 31190));
    $this->actingAs($this->stranger)->get("/compare?homes={$this->homes[0]->id}")->assertInertia(fn ($page) => $page->has('rows', 0));
});
