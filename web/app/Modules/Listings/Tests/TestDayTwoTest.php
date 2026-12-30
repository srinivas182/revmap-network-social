<?php

declare(strict_types=1);

namespace App\Modules\Listings\Tests;

use App\Models\User;
use App\Modules\Leads\Contracts\HomeBuyers;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Roles\Role;

/** What the testers found in round 2, on 28 December 2026. */
beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $member = app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->owner->forceFill(['last_role' => (string) $member->id])->save();
    $this->home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->owner->id, 'status' => 'active', 'kind' => 'residential', 'category' => 'House', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 480000]);
});

it('marks a home as sold when the form sends the price as text, as a browser does', function (): void {
    $this->actingAs($this->owner)->post("/listings/{$this->home->id}/status", ['status' => 'sold', 'sold_price' => '800000', 'show_sold_price' => '1', 'buyer' => ['name' => 'Ben Buyer', 'phone' => '0412 345 678']])->assertRedirect("/listings/{$this->home->id}");

    expect($this->home->refresh()->only(['status', 'sold_price']))->toBe(['status' => Status::Sold, 'sold_price' => 800000])
        ->and(app(HomeBuyers::class)->of($this->home->id))->toMatchArray(['name' => 'Ben Buyer']);
});

it('takes the name of the buyer later, once, when the home was marked as sold without one', function (): void {
    $this->actingAs($this->owner)->post("/listings/{$this->home->id}/status", ['status' => 'sold', 'sold_price' => 800000])->assertSessionHasNoErrors();
    expect(app(HomeBuyers::class)->of($this->home->id))->toBeNull();
    $this->post("/listings/{$this->home->id}/status", ['status' => 'sold', 'buyer' => ['name' => 'Ben Buyer']])->assertSessionHasNoErrors();
    expect(app(HomeBuyers::class)->of($this->home->id))->toMatchArray(['name' => 'Ben Buyer'])->and($this->home->refresh()->sold_price)->toBe(800000);
    $this->post("/listings/{$this->home->id}/status", ['status' => 'sold', 'buyer' => ['name' => 'Eve Else']])->assertStatus(409);
});

it('sells no package for a home that is sold', function (): void {
    $this->home->update(['status' => 'sold', 'package' => null]);

    expect(app(Listings::class)->needsPackage($this->home->refresh()))->toBeFalse();
});
