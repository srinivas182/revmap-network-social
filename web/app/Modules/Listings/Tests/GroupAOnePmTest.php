<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('media');
    app(Features::class)->change('site.public', Audience::Everyone, 'test');
    $person = function (Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create();
        $agency ??= Agency::query()->create(['name' => "Agency {$user->id}", 'owner_id' => $user->id]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->owner = $person(Role::Agency);
    $agency = Agency::query()->sole();
    $this->first = $person(Role::Agent, $agency);
    $this->second = $person(Role::Agent, $agency);
    $this->rival = $person(Role::Agent);
    $this->home = app(Listings::class)->save(new Listing(['agency_id' => $agency->id, 'agent_id' => $this->first->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '12', 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 700000, 'beds' => 3, 'published_at' => now()], null);
    $this->page = fn () => $this->get('/property/'.app(PublicHomes::class)->page($this->home->id)['slug']);
});

it('lets the primary agent give the first place to a colleague, and stay on the home', function (): void {
    $put = fn (User $who, array $with) => $this->actingAs($who)->put("/listings/{$this->home->id}/agents", $with);
    $put($this->first, ['agents' => [], 'first' => $this->rival->id])->assertSessionHasErrors('first');
    $put($this->first, ['agents' => [], 'first' => $this->second->id])->assertSessionHasNoErrors();
    expect($this->home->refresh())->agent_id->toBe($this->second->id)->with_agents->toBe([$this->first->id]);
    // Now the other one is first, so only that one and the agency decide.
    $put($this->first, ['agents' => [], 'first' => $this->first->id])->assertForbidden();
    $this->get("/listings/{$this->home->id}")->assertOk()->assertInertia(fn ($page) => $page->where('sellers.mayChoose', false));
});

it('asks for a bedroom in a house, new or changed, and not in a studio', function (): void {
    $put = fn (array $with) => $this->actingAs($this->first)->put("/listings/{$this->home->id}", $with);
    $this->home->update(['baths' => 1, 'land_m2' => 400]);
    $put(['beds' => 0])->assertSessionHasErrors('beds');
    expect($this->home->refresh()->beds)->toBe(3);
    $put(['beds' => 0, 'category' => 'Studio'])->assertSessionHasNoErrors();
    $this->home->refresh()->update(['status' => 'draft', 'category' => 'House', 'beds' => 3]);
    $put(['beds' => 0, 'must' => true, 'at' => 'details'])->assertSessionHasErrors('beds');
});
