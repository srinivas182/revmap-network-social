<?php

declare(strict_types=1);

namespace App\Modules\People\Tests;

use App\Models\User;
use App\Modules\Leads\Contracts\HomeBuyers;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\Office;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Mail;

/** The reports of 30 December, 1 pm. */
beforeEach(function (): void {
    Mail::fake();
    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->noah = User::factory()->create(['name' => 'Noah Reid']);
    $this->member = app(People::class)->add($this->noah, Role::Agent, $this->agency, 'active');
    $this->home = fn (string $status, array $more = []): Listing => Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->noah->id, 'kind' => 'residential', 'category' => 'House', 'status' => $status, 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000, 'published_at' => now(), ...$more]);
});

it('removes a person at once and gives the homes to a colleague, with numbers sent as text like a browser does', function (): void {
    $tom = User::factory()->create(['name' => 'Tom']);
    app(People::class)->add($tom, Role::Agent, $this->agency, 'active');
    $this->member->update(['leaves_on' => today()->addDays(9)]);
    $this->actingAs($this->owner)->delete("/team/{$this->member->id}", ['reason' => 'test', 'heir' => (string) $tom->id, 'last_day' => null])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->member->refresh()->status)->toBe('ended')->and($this->member->heir_id)->toBe($tom->id);
    $office = Office::query()->create(['agency_id' => $this->agency->id, 'name' => 'Lara']);
    $other = Membership::query()->where('user_id', $tom->id)->sole();
    $this->put("/team/{$other->id}", ['permissions' => ['listings'], 'office' => (string) $office->id, 'pays' => 'agency'])->assertSessionHasNoErrors();
    expect($other->refresh()->office_id)->toBe($office->id);
});

it('keeps a sold home as it was, and takes only a sold price that was missing', function (): void {
    $home = ($this->home)('sold', ['sold_on' => today()]);
    $this->actingAs($this->noah)->get("/listings/{$home->id}/edit")->assertRedirect("/listings/{$home->id}")->assertSessionHas('message', Listing::SOLD);
    $this->put("/listings/{$home->id}", ['headline' => 'New words'])->assertStatus(409);
    $this->post("/listings/{$home->id}/status", ['status' => 'active'])->assertStatus(409);
    $this->put("/listings/{$home->id}/photos", ['order' => [1]])->assertStatus(409);
    $this->post("/listings/{$home->id}/status", ['status' => 'sold', 'sold_price' => '750000'])->assertSessionHasNoErrors();
    expect($home->refresh()->sold_price)->toBe(750000)->and($home->headline)->toBeNull();
    $this->post("/listings/{$home->id}/status", ['status' => 'sold', 'sold_price' => '1'])->assertStatus(409);
    expect(app(HomeBuyers::class)->of($home->id))->toBeNull();
});

it('takes only names of real roles for their order', function (): void {
    $hq = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($hq)->put('/admin/settings/people.role-order', ['value' => 'agent,agnecy', 'reason' => 'test'])->assertSessionHasErrors('value');
    $this->put('/admin/settings/people.role-order', ['value' => 'agent,agency,buyer', 'reason' => 'test'])->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('people.role-order'))->toBe('agent,agency,buyer');
});

it('finds a member by the code in Messages', function (): void {
    app(Features::class)->change('inbox.on', Audience::Everyone, 'test');
    $mia = User::factory()->create(['name' => 'Mia Chen']);
    app(People::class)->add($mia, Role::Buyer, null, 'active');
    $this->actingAs($this->noah)->getJson('/messages/people?role=buyer&q='.strtolower((string) $mia->share_code))->assertOk()->assertJsonPath('0.id', $mia->id)->assertJsonPath('0.label', fn (string $label): bool => str_ends_with($label, "member {$mia->share_code}"));
});

it('has a form on Contact us', function (): void {
    foreach (['site.public', 'support.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $this->get('/contact')->assertOk()->assertInertia(fn ($page) => $page->where('asks', true));
    $this->get('/about')->assertInertia(fn ($page) => $page->where('asks', false));
});
