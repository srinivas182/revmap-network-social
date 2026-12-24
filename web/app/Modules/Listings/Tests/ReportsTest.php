<?php

declare(strict_types=1);

namespace App\Modules\Listings\Tests;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('lets anyone report a home, and takes it off the site for good', function (): void {
    Mail::fake();
    foreach (['site.public', 'listings.reports'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $agent = User::factory()->create(['name' => 'Mia Chen']);
    app(People::class)->add($agent, Role::Agent, null, 'active');
    $home = Listing::query()->create(['agent_id' => $agent->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000]);
    $homes = app(PublicHomes::class);
    $this->postJson("/report/home/{$home->id}", [])->assertJsonValidationErrors('why');
    $this->postJson("/report/home/{$home->id}", ['why' => 'fake', 'words' => 'They want a bond before I see it'])->assertOk();
    $this->postJson("/report/home/{$home->id}", ['why' => 'fake', 'company_url' => 'x'])->assertOk();
    expect(DB::table('listing_reports')->count())->toBe(1);
    $admin = User::factory()->create(['is_staff' => true]);
    $this->actingAs($admin)->get('/admin/work')->assertInertia(fn ($page) => $page->where('items.0.kind', 'Reported home'));
    $this->get('/admin/listings/reports')->assertInertia(fn ($page) => $page->has('homes', 1)->where('homes.0.reports.0.words', 'They want a bond before I see it'));
    $this->post("/admin/listings/{$home->id}/decide", ['do' => 'hold'])->assertSessionHasErrors('reason');
    $this->post("/admin/listings/{$home->id}/decide", ['do' => 'hold', 'reason' => 'We could not reach the owner'])->assertSessionHasNoErrors();
    expect($homes->find($home->id))->toBeNull()->and($homes->page($home->id))->toBeNull()->and($homes->after(0, 10))->toBe([])->and(DB::table('alerts')->where('user_id', $agent->id)->value('kind'))->toBe('home');
    $this->postJson("/report/home/{$home->id}", ['why' => 'fake'])->assertNotFound();
    // The agent, or their CRM, cannot bring it back.
    app(Listings::class)->move($home->refresh(), Status::UnderOffer, $agent);
    expect($homes->find($home->id))->toBeNull();
    $this->post("/admin/listings/{$home->id}/decide", ['do' => 'show']);
    expect($homes->find($home->id))->not->toBeNull();
    $this->actingAs($agent)->post("/admin/listings/{$home->id}/decide", ['do' => 'show'])->assertNotFound();
});
