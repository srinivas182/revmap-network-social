<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Pulse\Beat;
use App\Modules\Pulse\OnAccountErased;
use App\Modules\Sellers\Seller;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    foreach (['module.pulse', 'site.public', 'leads.on', 'module.sellers'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $this->travelTo('2027-04-19 02:00');
    $agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => User::factory()->create()->id]);
    $join = function (string $name, Role $role, ?Agency $at = null): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $at, 'active')->id])->save();

        return $user;
    };
    $this->mia = $join('Mia Chen', Role::Agent, $agency);
    $this->tom = $join('Tom Other', Role::Agent, Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => User::factory()->create()->id]));
    $this->ben = $join('Ben Buyer', Role::Buyer);
    $this->cat = $join('Cat Cole', Role::Buyer);
    $this->ann = $join('Ann Archer', Role::Seller);
    $this->home = app(Listings::class)->save(new Listing(['agency_id' => $agency->id, 'agent_id' => $this->mia->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'published_at' => now()], $this->mia, 'test');
    $this->beat = fn (string $kind, ?string $way = null) => $this->withHeader('User-Agent', 'Mozilla/5.0')->postJson("/pulse/{$this->home->id}", array_filter(['kind' => $kind, 'way' => $way]));
});

it('counts what visitors do, and not what the agent or a robot does', function (): void {
    ($this->beat)('view')->assertNoContent();
    ($this->beat)('view')->assertNoContent();
    ($this->beat)('share', 'whatsapp')->assertNoContent();
    ($this->beat)('dance')->assertUnprocessable();
    $this->withHeader('User-Agent', 'Googlebot')->postJson("/pulse/{$this->home->id}", ['kind' => 'view'])->assertNoContent();
    $this->actingAs($this->mia);
    ($this->beat)('view')->assertNoContent();
    expect(DB::table('home_pulses')->orderBy('id')->get(['kind', 'way', 'times', 'hour'])->map(fn (object $one): array => (array) $one)->all())->toBe([['kind' => 'view', 'way' => '', 'times' => 2, 'hour' => 12], ['kind' => 'share', 'way' => 'whatsapp', 'times' => 1, 'hour' => 12]]);
    // Nothing is counted for a home that nobody may see.
    auth()->logout();
    $this->home->update(['status' => 'withdrawn']);
    ($this->beat)('view')->assertNoContent();
    expect(DB::table('home_pulses')->sum('times'))->toBe(3);
});

it('shows members with a code, the most serious first, and never a name', function (): void {
    $this->actingAs($this->ben);
    array_map(fn (string $kind) => ($this->beat)($kind), ['view', 'photos', 'plan', 'save', 'call']);
    $this->actingAs($this->cat);
    ($this->beat)('view');
    app(VisitLeads::class)->note($this->home->id, ['name' => 'Ben Buyer', 'email' => $this->ben->email, 'phone' => null], $this->ben->id, 'visit', 'Saturday', 'I agree', ['visit'], true);

    $this->actingAs($this->mia)->get("/pulse/{$this->home->id}")->assertOk()->assertDontSee('Ben Buyer')->assertInertia(fn ($page) => $page->component('pulse/show')->has('report.members', 2)->where('report.members.0.points', 43)->where('report.members.0.level', 'Hot')->where('report.members.0.did.0.label', 'Booked an inspection')->where('report.members.1.level', 'Looking')->where('report.counts.visits', 1)->where('report.counts.asks', 1)->where('report.counts.saves', 1));
    $this->get('/pulse')->assertInertia(fn ($page) => $page->component('pulse/index')->where('homes.0.asks', 1)->where('homes.0.members', 2));
    // Another agent sees nothing of it, and a buyer has no page for it.
    $this->actingAs($this->tom)->get("/pulse/{$this->home->id}")->assertNotFound();
    $this->get('/pulse')->assertInertia(fn ($page) => $page->has('homes', 0));
    $this->actingAs($this->ben)->get("/pulse/{$this->home->id}")->assertNotFound();
    // The seller sees what happens, and nothing about single people.
    Seller::query()->create(['listing_id' => $this->home->id, 'user_id' => $this->ann->id, 'email' => $this->ann->email, 'status' => 'active']);
    $this->actingAs($this->ann)->get("/pulse/{$this->home->id}")->assertInertia(fn ($page) => $page->where('seesMembers', false)->has('report.members', 0)->where('report.counts.saves', 1));
});

it('gives the report as PDF, Excel and CSV for the chosen days', function (): void {
    $this->actingAs($this->ben);
    ($this->beat)('photos');
    $this->actingAs($this->mia);
    expect($this->get("/pulse/{$this->home->id}/file/pdf?span=7")->assertOk()->getContent())->toStartWith('%PDF')
        ->and($this->get("/pulse/{$this->home->id}/file/xlsx?span=7")->assertOk()->getContent())->toStartWith('PK')
        ->and($this->get("/pulse/{$this->home->id}/file/csv?from=2027-04-19&to=2027-04-19")->assertOk()->streamedContent())->toContain('M-')->not->toContain('Ben');
    $this->get("/pulse/{$this->home->id}?from=2027-04-18&to=2027-04-01")->assertSessionHasErrors('to');
    $this->get("/pulse/{$this->home->id}?from=2027-04-18&to=2027-04-29")->assertSessionHasErrors('to');
    $this->actingAs($this->tom)->get("/pulse/{$this->home->id}/file/csv")->assertNotFound();
});

it('forgets after a year, and with the account', function (): void {
    DB::table('home_pulses')->insert(['listing_id' => $this->home->id, 'user_id' => $this->cat->id, 'kind' => 'view', 'day' => '2026-04-01', 'hour' => 9]);
    expect(app(Beat::class)->forget())->toBe(1);
    $this->actingAs($this->ben);
    ($this->beat)('view');
    app(OnAccountErased::class)->handle(new RecordedEvent(['name' => 'account.erased', 'payload' => ['user_id' => $this->ben->id]]));
    expect(DB::table('home_pulses')->count())->toBe(0);
});
