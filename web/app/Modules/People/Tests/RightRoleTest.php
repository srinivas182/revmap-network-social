<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Call;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Offers\Round;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Modules\People\RolesController;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Mail::fake();
    foreach (['people.right-role', 'people.more-roles', 'leads.on', 'module.offers', 'module.sellers', 'billing.on', 'access.app'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    app(Settings::class)->set('offers.advice', 'Sample Lawyers', 'test');
    $this->person = User::factory()->create(['name' => 'Pat Many']);
    $this->agency = fn (string $name): Agency => Agency::query()->create(['name' => $name, 'owner_id' => User::factory()->create()->id]);
    $this->hold = fn (Role $role, ?Agency $agency = null, string $status = 'active', ?array $may = null): Membership => app(People::class)->add($this->person, $role, $agency, $status, $may);
    $this->use = fn (Membership $one) => $this->person->forceFill(['last_role' => (string) $one->id])->save();
    $this->now = fn (): string => (string) $this->person->refresh()->last_role;
    $this->home = fn (Agency $agency): Listing => Listing::query()->create(['agency_id' => $agency->id, 'agent_id' => $this->person->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000]);
    $this->lead = function (Agency $agency): Lead {
        $board = Board::ofAgency($agency->id);

        return Lead::query()->create(['board' => $board, 'stage_id' => Board::stages($board)->firstOrFail()->id, 'agent_id' => $this->person->id, 'kind' => 'home', 'subject_id' => ($this->home)($agency)->id, 'about' => '1 Bay Road', 'name' => 'Ben Buyer', 'email' => 'ben@example.test', 'agreed' => 'Yes', 'wants' => [], 'reasons' => [], 'moved_at' => now()]);
    };
});

it('opens a link in the role that it is for, and says so', function (): void {
    $buyer = ($this->hold)(Role::Buyer);
    $bay = ($this->hold)(Role::Agent, ($this->agency)('Bay Realty'));
    $hill = ($this->hold)(Role::Staff, ($this->agency)('Hill Homes'));
    ($this->use)($buyer);
    $this->actingAs($this->person);

    $page = $this->get('/leads')->assertOk();
    expect($page->inertiaProps('myRole.agency'))->toBe('Bay Realty')->and($page->inertiaProps('flash.message'))->toBe('Opened as Agent, Bay Realty.')->and(($this->now)())->toBe((string) $bay->id);

    // The same kind of page of the other agency: the lead decides, not the order of the roles.
    $lead = ($this->lead)($hill->agency()->firstOrFail());
    $page = $this->get("/leads/{$lead->id}")->assertOk();
    expect($page->inertiaProps('myRole.agency'))->toBe('Hill Homes')->and(($this->now)())->toBe((string) $hill->id);

    // Nothing is said when the role already fits.
    expect($this->get("/leads/{$lead->id}")->assertOk()->inertiaProps('flash.message'))->toBeNull();
});

it('looks for a role that may, when this one may not', function (): void {
    $small = ($this->hold)(Role::Staff, ($this->agency)('Bay Realty'), may: [Permission::Listings->value]);
    $big = ($this->hold)(Role::Staff, ($this->agency)('Hill Homes'));
    ($this->use)($small);
    expect($this->actingAs($this->person)->get('/leads')->assertOk()->inertiaProps('myRole.id'))->toBe((string) $big->id);
});

it('stays "not found" for anyone without the role, and keeps the role they had', function (): void {
    $buyer = ($this->hold)(Role::Buyer);
    ($this->hold)(Role::Socialiser);
    ($this->use)($buyer);
    $this->actingAs($this->person)->get('/leads')->assertNotFound();
    $other = ($this->lead)(($this->agency)('Not mine'));
    ($this->hold)(Role::Agent, ($this->agency)('Bay Realty'));
    $page = $this->get("/leads/{$other->id}")->assertNotFound();
    expect(($this->now)())->toBe((string) $buyer->id)->and($page->inertiaProps('flash.message'))->toBeNull();
    $this->get('/admin')->assertNotFound();
});

it('does not change the role for a page that refreshes itself, looks ahead, or sits in another site', function (array $headers): void {
    $buyer = ($this->hold)(Role::Buyer);
    ($this->hold)(Role::Agent, ($this->agency)('Bay Realty'));
    ($this->use)($buyer);
    $this->actingAs($this->person)->get('/leads', $headers)->assertNotFound();
    expect(($this->now)())->toBe((string) $buyer->id);
})->with(['part of a page' => [['X-Inertia-Partial-Component' => 'leads/index', 'X-Inertia-Partial-Data' => 'leads']], 'looks ahead' => [['Purpose' => 'prefetch']], 'a picture elsewhere' => [['Sec-Fetch-Dest' => 'image']], 'a script' => [['Accept' => 'application/json']]]);

it('changes nothing when the role changed in another tab', function (): void {
    $buyer = ($this->hold)(Role::Buyer);
    $hill = ($this->agency)('Hill Homes');
    ($this->hold)(Role::Agency, $hill);
    ($this->use)($buyer);
    $lead = ($this->lead)($hill);
    $this->actingAs($this->person)->from('/leads')->post("/leads/{$lead->id}/note", ['words' => 'Hello'])->assertRedirect('/leads')->assertSessionHas('message', 'This needs your Agency owner role, and you are using another one now. Nothing was changed.');
    expect(DB::table('lead_events')->where('lead_id', $lead->id)->count())->toBe(0)->and(($this->now)())->toBe((string) $buyer->id);
    $this->postJson("/leads/{$lead->id}/note", ['words' => 'Hello'])->assertStatus(409)->assertJsonPath('code', 'other-role');
});

it('opens a round of offers on the side that sells', function (): void {
    $buyer = ($this->hold)(Role::Buyer);
    $agent = ($this->hold)(Role::Agent, ($this->agency)('Bay Realty'));
    ($this->use)($buyer);
    $round = Round::query()->create(['listing_id' => ($this->home)($agent->agency()->firstOrFail())->id, 'opened_by' => $this->person->id, 'late_minutes' => 10, 'shows' => 'none', 'ends_at' => now()->addWeek(), 'first_end' => now()->addWeek(), 'terms' => ['deposit' => 10, 'days' => 60, 'conditions' => [], 'note' => null]]);
    $this->actingAs($this->person)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->component('offers/board')->where('myRole.id', (string) $agent->id));
});

it('tells the app which role a link needs, before it opens', function (): void {
    $buyer = ($this->hold)(Role::Buyer);
    $agent = ($this->hold)(Role::Agent, ($this->agency)('Bay Realty'));
    ($this->use)($buyer);
    $lead = ($this->lead)($agent->agency()->firstOrFail());
    $this->actingAs($this->person);
    $ask = fn (string $path) => $this->post('/test-role-for', ['path' => $path])->json('changed');
    Route::middleware(['web', 'auth'])->post('/test-role-for', [RolesController::class, 'openFor']);
    expect($ask('/search'))->toBeFalse()->and($ask('/no/such/page'))->toBeFalse()->and(($this->now)())->toBe((string) $buyer->id)
        ->and($ask("/leads/{$lead->id}"))->toBeTrue()->and(($this->now)())->toBe((string) $agent->id)
        ->and($ask("/leads/{$lead->id}"))->toBeFalse();
});

it('works as before while the switch is off', function (): void {
    app(Features::class)->change('people.right-role', Audience::Off, 'test');
    $buyer = ($this->hold)(Role::Buyer);
    ($this->hold)(Role::Agent, ($this->agency)('Bay Realty'));
    ($this->use)($buyer);
    $this->actingAs($this->person)->get('/leads')->assertNotFound();
});

it('lets a role that was never approved look, and change nothing', function (Role $role): void {
    ($this->use)(($this->hold)($role, null, 'todo'));
    $this->actingAs($this->person);
    $tried = 0;

    foreach (Route::getRoutes() as $route) {
        $lists = array_filter($route->gatherMiddleware(), fn (mixed $one): bool => is_string($one) && str_starts_with($one, 'role:'));
        $fits = $lists !== [] && array_filter($lists, fn (string $one): bool => ! in_array($role->value, explode(',', substr($one, 5)), true)) === [];
        $isEarly = array_filter($lists, fn (string $one): bool => in_array(EnsureRole::EARLY, explode(',', substr($one, 5)), true)) !== [];

        if (! $fits || $isEarly || in_array('GET', $route->methods(), true) || str_starts_with($route->uri(), 'api/') || ! app(Features::class)->enabled(...[str_starts_with($route->uri(), 'crm') ? 'feeds.self-service' : 'leads.on', $this->person])) {
            continue;
        }

        $answer = $this->from('/dashboard')->call($route->methods()[0], '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()));
        expect($answer->getStatusCode())->toBeIn([302, 403, 404], $route->uri());
        // The door answers before the page has looked at anything.
        $answer->getStatusCode() === 302 && $answer->assertSessionHas('message', 'This opens after we approve your details.');
        $tried++;
    }

    expect($tried)->toBeGreaterThan(3);
})->with([Role::Agent, Role::Agency, Role::PropertyManager, Role::BuyersAgent]);

it('shows every role with what it does and what it still needs', function (): void {
    app(Settings::class)->set('people.community-alone', false, 'test');
    $buyer = ($this->hold)(Role::Buyer);
    ($this->use)($buyer);
    $this->actingAs($this->person)->post('/roles', ['role' => 'community'])->assertRedirect();
    $group = Membership::query()->where('role', 'community')->sole();
    $mine = collect($this->get('/roles')->inertiaProps('mine'))->keyBy('key');
    expect($mine['buyer'])->toMatchArray(['isOpen' => true, 'isNow' => false, 'needs' => [], 'mayDrop' => false])
        ->and($mine['community'])->toMatchArray(['isOpen' => false, 'isNow' => true, 'href' => "/checks/{$group->id}", 'mayDrop' => true])
        ->and(array_column($mine['community']['needs'], 'state', 'title'))->toBe(['Your ABN' => 'todo', 'Proof that you may speak for the group' => 'todo', 'A safer way to sign in' => 'done'])
        ->and(array_column($this->get('/roles')->inertiaProps('open'), 'key'))->not->toContain('buyer', 'community', 'staff', 'admin');

    // A wrong choice goes away; a role that works does not.
    $this->delete("/roles/{$buyer->id}")->assertNotFound();
    $this->delete("/roles/{$group->id}")->assertRedirect('/roles');
    expect($group->refresh()->status)->toBe('ended')->and(($this->hold)(Role::Community, null, 'todo')->id)->not->toBe($group->id);
    $theirs = app(People::class)->add(User::factory()->create(), Role::Agent);
    $this->delete("/roles/{$theirs->id}")->assertNotFound();
});

it('offers two more roles on the dashboard, and one press adds one', function (): void {
    ($this->use)(($this->hold)(Role::Buyer));
    $this->actingAs($this->person);
    expect(array_column($this->get('/dashboard')->inertiaProps('more'), 'key'))->toBe(['seller', 'socialiser']);
    $this->post('/roles', ['role' => 'seller'])->assertRedirect('/dashboard');
    $page = $this->get('/dashboard');
    expect($page->inertiaProps('myRole.key'))->toBe('seller')->and(array_column($page->inertiaProps('more'), 'key'))->toBe(['socialiser']);
    app(Features::class)->change('people.more-roles', Audience::Off, 'test');
    expect($this->get('/dashboard')->inertiaProps('more'))->toBe([]);
});

it('says on each role only what waits in that role', function (): void {
    app(Features::class)->change('assistant.calls', Audience::Everyone, 'test');
    ($this->use)(($this->hold)(Role::Buyer));
    $agent = ($this->hold)(Role::Agent, ($this->agency)('Bay Realty'));
    $lead = ($this->lead)($agent->agency()->firstOrFail());
    Call::query()->create(['token' => str_repeat('a', 40), 'caller' => str_repeat('b', 40), 'kind' => 'home', 'about' => '1 Bay Road', 'name' => 'Ben Buyer', 'email' => 'ben@example.test', 'agent_id' => $this->person->id, 'lead_id' => $lead->id, 'starts_at' => now()->addHours(2), 'ends_at' => now()->addHours(2)->addMinutes(15), 'zone' => 'Australia/Melbourne', 'status' => 'booked', 'agreed' => 'Yes']);
    $mine = collect($this->actingAs($this->person)->get('/roles')->inertiaProps('mine'))->keyBy('key');
    expect($mine['agent']['first'])->toStartWith('Call Ben Buyer at')->and($mine['buyer']['waiting'])->toBe(0);
});
