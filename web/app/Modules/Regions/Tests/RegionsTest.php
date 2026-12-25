<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Regions\Playbook;
use App\Modules\Regions\Region;
use App\Platform\Audit\AuditEntry;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->hq = staff();
    $this->form = ['name' => 'Geelong', 'state' => 'VIC', 'postcodes' => '3214-3216, 3220 and 3228', 'opens_on' => '2027-03-01', 'agencies' => 1, 'homes' => 1, 'buyers' => 1, 'adverts' => 1];
});

it('reads postcodes the way people write them', function (): void {
    $this->actingAs($this->hq)->post('/admin/regions', $this->form)->assertRedirect();
    expect(Region::query()->sole()->postcodes)->toBe(['3214', '3215', '3216', '3220', '3228']);

    $this->post('/admin/regions', [...$this->form, 'name' => 'Ballarat', 'postcodes' => 'the hills'])->assertSessionHasErrors('postcodes');
    $this->post('/admin/regions', $this->form)->assertSessionHasErrors('name');
    // A slip such as 3000-9000 does not take in half the country.
    $this->post('/admin/regions', [...$this->form, 'name' => 'Bendigo', 'postcodes' => '3000-9000, 3550'])->assertSessionHasNoErrors();
    expect(Region::query()->where('name', 'Bendigo')->sole()->postcodes)->toBe(['3550']);
});

it('counts what is there, and shows how far each agency is', function (): void {
    $this->actingAs($this->hq)->post('/admin/regions', $this->form);
    $region = Region::query()->sole();
    $counted = fn (): array => collect($this->get("/admin/regions/{$region->id}")->viewData('page')['props']['counted'])->mapWithKeys(fn (array $one): array => [$one['key'] => $one['have']])->all();
    expect($counted())->toMatchArray(['agencies' => 0, 'homes' => 0]);

    $owner = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Bay Homes', 'owner_id' => $owner->id]);
    app(People::class)->add($owner, Role::Agency, $agency, 'active');
    DB::table('offices')->insert(['agency_id' => $agency->id, 'name' => 'Geelong', 'address' => '1 Sample Street, Geelong VIC 3220', 'created_at' => now(), 'updated_at' => now()]);
    // Its office is here, so it counts before its first home.
    expect($counted())->toMatchArray(['agencies' => 1, 'homes' => 0]);

    Listing::query()->create(['agency_id' => $agency->id, 'agent_id' => $owner->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Hill Street', 'suburb' => 'Town', 'state' => 'VIC', 'postcode' => '3220', 'published_at' => now()]);
    Listing::query()->create(['agency_id' => $agency->id, 'agent_id' => $owner->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Hill Street', 'suburb' => 'Town', 'state' => 'VIC', 'postcode' => '3000', 'published_at' => now()]);
    expect($counted())->toMatchArray(['agencies' => 1, 'homes' => 1]);

    $this->get("/admin/regions/{$region->id}")->assertInertia(fn ($page) => $page->component('regions/show')->where('agencies.headings', ['Joined', 'CRM sends homes', 'First home live', 'First lead'])
        ->where('agencies.rows.0.name', 'Bay Homes')->where('agencies.rows.0.days.1', null)->whereNot('agencies.rows.0.days.2', null));
});

it('keeps who did each step, and asks why when a region opens too early', function (): void {
    $this->actingAs($this->hq)->post('/admin/regions', $this->form);
    $region = Region::query()->sole();
    $this->put("/admin/regions/{$region->id}/steps/training", ['done' => true]);
    $this->put("/admin/regions/{$region->id}/steps/nothing", ['done' => true])->assertNotFound();
    expect($region->refresh()->ticks['training']['by'])->toBe($this->hq->id);

    $this->post("/admin/regions/{$region->id}/open")->assertSessionHasErrors('reason');
    expect($region->refresh()->opened_at)->toBeNull();
    $this->post("/admin/regions/{$region->id}/open", ['reason' => 'The first agency starts today'])->assertSessionHasNoErrors();
    expect($region->refresh()->opened_at)->not->toBeNull()->and(AuditEntry::query()->where('action', 'region.opened')->sole()->reason)->toBe('The first agency starts today');
    $this->post("/admin/regions/{$region->id}/open", ['reason' => 'Again'])->assertStatus(409);

    $this->put("/admin/regions/{$region->id}/steps/training", ['done' => false]);
    expect($region->refresh()->ticks)->toBe([]);
});

it('has only steps that lead somewhere', function (): void {
    foreach (array_filter(array_column(Playbook::STEPS, 3)) as $page) {
        expect([$page, $this->actingAs($this->hq)->get($page)->getStatusCode()])->toBe([$page, 200]);
    }
});
