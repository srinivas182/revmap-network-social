<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Tests;

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\People\People;
use App\Modules\Rewards\Activities;
use App\Modules\Rewards\RewardRule;
use App\Modules\Rewards\Terms;
use App\Modules\Sharing\Contracts\Brought;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-05 10:00', 'Australia/Melbourne'));
    app(Features::class)->change('rewards.on', Audience::Everyone, 'test');
    $this->agent = User::factory()->create(['name' => 'Noah Agent']);
    app(People::class)->add($this->agent, Role::Agent, null, 'active');
    $this->home = Listing::query()->create(['agent_id' => $this->agent->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000, 'published_at' => now()]);
    RewardRule::query()->create(['name' => 'SNB', 'kind' => 'listing', 'part' => 'social', 'status' => 'live', 'live_at' => now(), 'terms' => Terms::from(['shares' => ['sre' => 2000, 'sharer' => 8000], 'credit' => 'top', 'points' => Terms::TOP_POINTS, 'top' => 5, 'least' => 200, 'fades' => 180])->toArray()]);
    [$this->ana, $this->ben, $this->cat] = [User::factory()->create(['name' => 'Ana Sharer']), User::factory()->create(['name' => 'Ben Sharer']), User::factory()->create(['name' => 'Cat Sharer'])];
    $did = fn (User $who, string $person, array $steps): Brought => new Brought($person, null, (string) array_key_last($steps), [['user' => $who->id, 'title' => '1 Bay Road', 'at' => CarbonImmutable::now(), 'own' => false]], CarbonImmutable::now(), array_map(fn (int $ago): CarbonImmutable => CarbonImmutable::now()->subDays($ago), $steps));
    $this->mock(ShareTrail::class)->shouldReceive('forHome')->andReturn([$did($this->ana, 'lead:1', ['asked' => 90, 'offered' => 0]), $did($this->ben, 'lead:2', ['asked' => 0]), $did($this->cat, 'visitor:3', ['opened' => 0])])->getMock()->shouldIgnoreMissing();
    $this->hq = User::factory()->create(['is_staff' => true]);
    app(People::class)->add($this->hq, Role::Admin, null, 'active');
});

it('ranks who shared, shows how each step fades, and gives names to SRE only', function (): void {
    $page = $this->actingAs($this->hq)->get("/engagement/{$this->home->id}")->assertOk();
    // Asked 90 days ago counts half: 6, and the offer of today 40.
    $page->assertInertia(fn ($page) => $page->has('report.rows', 3)->where('report.rows.0.name', 'Ana Sharer')->where('report.rows.0.score', 46)->where('report.rows.0.in', true)->where('report.rows.1.score', 12)->where('report.rows.2.in', false)->has('report.activities', 51));
    $seen = $this->actingAs($this->agent)->get("/engagement/{$this->home->id}")->assertOk()->getContent();
    expect($seen)->not->toContain('Ana Sharer')->toContain((string) $this->ana->refresh()->share_code);
    expect($this->get("/engagement/{$this->home->id}/file")->assertOk()->streamedContent())->toContain('Engagement report', 'Made an offer')->not->toContain('Ana Sharer');
    $this->actingAs($this->ana)->get("/engagement/{$this->home->id}")->assertNotFound();
});

it('lists only the homes of the agent, and finds one by its address', function (): void {
    DB::table('share_steps')->insert(['listing_id' => $this->home->id, 'step' => 'asked', 'person' => 'lead:1', 'visitor' => str_repeat('a', 32), 'created_at' => now()]);
    $this->actingAs($this->agent)->get('/engagement')->assertInertia(fn ($page) => $page->has('homes', 1));
    $this->actingAs($this->hq)->get('/engagement?q=bay')->assertInertia(fn ($page) => $page->has('homes', 1));
    $this->get('/engagement?q=nowhere')->assertInertia(fn ($page) => $page->has('homes', 0));
    $other = User::factory()->create();
    app(People::class)->add($other, Role::Agent, null, 'active');
    $this->actingAs($other)->get('/engagement')->assertInertia(fn ($page) => $page->has('homes', 0));
});

it('holds the 51 activities once each, and money only from tier 3', function (): void {
    expect(array_column(Activities::ALL, 0))->toBe(range(1, 51));
    foreach (Activities::ALL as $one) {
        expect(! $one[5] || $one[3] >= 3)->toBeTrue();
    }
});
