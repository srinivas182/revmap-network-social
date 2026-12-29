<?php

declare(strict_types=1);

namespace App\Modules\Listings\Tests;

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Terms;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Roles\Role;

/** What the testers found on 29 December 2026: the terms of a rental, a shop and an auction. */
beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $this->owner->forceFill(['last_role' => (string) app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active')->id])->save();
    $this->home = fn (array $with = []): Listing => Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->owner->id, 'status' => 'draft', 'kind' => 'residential', 'category' => 'House', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', ...$with]);
    $this->save = fn (Listing $home, array $with) => $this->actingAs($this->owner)->put("/listings/{$home->id}", $with);
});

it('keeps the lease of a rental, and shows the rent a week or a month', function (): void {
    $home = ($this->home)(['is_rental' => true, 'rent_week' => 600]);
    ($this->save)($home, ['terms' => ['show' => 'month', 'lease' => 'other']])->assertSessionHasErrors('terms.lease_words');
    ($this->save)($home, ['terms' => ['show' => 'month', 'lease' => 'other', 'lease_words' => '18 months']])->assertSessionHasNoErrors();

    $home->refresh();
    expect(Terms::month(600))->toBe(2600)->and($home->priceLabel())->toContain('2,600')
        ->and(array_column(Terms::said($home), 'value', 'label'))->toMatchArray(['Lease' => '18 months', 'Rent a week' => '$600']);
});

it('asks for the day of an auction, and says where it is', function (): void {
    $home = ($this->home)(['price' => 640000]);
    ($this->save)($home, ['authority' => 'auction'])->assertSessionHasErrors('auction_on');
    ($this->save)($home, ['authority' => 'auction', 'auction_on' => now()->addMonth()->format('Y-m-d\TH:i'), 'terms' => ['auction_place' => 'On site']])->assertSessionHasNoErrors();
    expect(array_column(Terms::said($home->refresh()), 'value', 'label'))->toMatchArray(['Way of selling' => 'Auction', 'Auction at' => 'On site']);
});

it('refuses numbers and days that cannot be right', function (): void {
    $shop = ($this->home)(['kind' => 'commercial', 'category' => 'Offices', 'is_rental' => true]);
    ($this->save)($shop, ['terms' => ['psm_from' => 400, 'psm_to' => 300]])->assertSessionHasErrors('terms.psm_to');
    ($this->save)($shop, ['terms' => ['lease_ends' => now()->subMonth()->toDateString()]])->assertSessionHasErrors('terms.lease_ends');
    ($this->save)($shop, ['terms' => ['psm_from' => 300, 'psm_to' => 400, 'outgoings' => 12000]])->assertSessionHasNoErrors();
    expect(array_column(Terms::said($shop->refresh()), 'value', 'label'))->toMatchArray(['Per square metre a year' => '$300 to $400', 'Outgoings a year, about' => '$12,000']);
});
