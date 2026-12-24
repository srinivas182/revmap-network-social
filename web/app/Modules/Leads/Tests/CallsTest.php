<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    foreach (['leads.on', 'leads.calls', 'listings.helper', 'site.public'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $person = function (Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create();
        $agency ??= Agency::query()->create(['name' => "Agency {$user->id}", 'owner_id' => $user->id]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->owner = $person(Role::Agency);
    $agency = Agency::query()->sole();
    $this->agent = $person(Role::Agent, $agency);
    $this->rival = $person(Role::Agency);
    $this->home = app(Listings::class)->save(new Listing(['agency_id' => $agency->id, 'agent_id' => $this->agent->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '12', 'street' => 'Hidden Lane', 'show_address' => false, 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 712345, 'show_price' => false, 'price_text' => 'Contact agent', 'beds' => 3, 'published_at' => now()->subDays(40)], null);
    $this->asks = function (string $name, array $with = []): Lead {
        $this->travel(1)->minutes();
        $this->postJson("/ask/home/{$this->home->id}", ['name' => $name, 'email' => str($name)->slug().'@example.com', 'phone' => '0412'.substr((string) crc32($name), 0, 6), 'message' => 'Is it still for sale?', 'wants' => ['question'], 'agree' => true, 'agreement' => $this->getJson("/ask/home/{$this->home->id}")->json('agreement'), ...$with])->assertOk();

        return Lead::query()->latest('id')->firstOrFail();
    };
});

it('puts the best person first, and brings back who did not answer', function (): void {
    $cool = ($this->asks)('Cool Person');
    $hot = ($this->asks)('Hot Person', ['wants' => ['visit', 'contract'], 'message' => 'We are cash buyers and want to see it today.']);
    ($this->asks)('No Phone', ['phone' => null]);
    $this->actingAs($this->agent)->get('/leads/calls')->assertOk()->assertInertia(fn ($page) => $page->where('left', 2)->where('lead.name', 'Hot Person')->where('lead.prep.wants.0', 'See it')->has('lead.prep.ask', 3)->where('next.0.name', 'Cool Person'));
    $this->get("/leads/calls?skip={$hot->id}")->assertInertia(fn ($page) => $page->where('lead.name', 'Cool Person'));
    $this->get("/leads/calls?skip={$hot->id},{$cool->id}")->assertInertia(fn ($page) => $page->where('lead.name', 'Hot Person'));
    $this->post("/leads/{$hot->id}/called", ['how' => 'none', 'words' => 'Rang out'])->assertRedirect('/leads/calls');
    $this->post("/leads/{$cool->id}/called", ['how' => 'spoke']);
    $this->get('/leads/calls')->assertInertia(fn ($page) => $page->where('left', 0)->where('done', 2));
    $this->travel(1)->days();
    $this->get('/leads/calls')->assertInertia(fn ($page) => $page->where('left', 1)->where('lead.name', 'Hot Person')->where('lead.reminder', 'Call again'));
    expect(DB::table('lead_events')->where('lead_id', $hot->id)->where('kind', 'call')->value('words'))->toBe('No answer. Rang out');
});

it('keeps the call list of one agency away from another', function (): void {
    $lead = ($this->asks)('Jo Citizen');
    $this->actingAs($this->rival)->get('/leads/calls')->assertInertia(fn ($page) => $page->where('left', 0)->where('lead', null));
    $this->post("/leads/{$lead->id}/called", ['how' => 'spoke'])->assertNotFound();
    $this->getJson("/listings/{$this->home->id}/helper")->assertNotFound();
    $this->postJson("/listings/{$this->home->id}/helper/post", ['where' => 'text'])->assertNotFound();
});

it('shows how a home does, and what helps most', function (): void {
    $lead = ($this->asks)('Jo Citizen');
    DB::table('lead_events')->insert(array_map(fn (string $kind): array => ['lead_id' => $lead->id, 'kind' => $kind, 'words' => $kind === 'feedback' ? 'Likes it' : null, 'created_at' => now()], ['booked', 'booked', 'visited', 'feedback']));
    $now = $this->actingAs($this->agent)->getJson("/listings/{$this->home->id}/helper")->assertOk()->json();
    expect($now)->toMatchArray(['all' => 1, 'waiting' => 1, 'booked' => 1, 'came' => 1, 'liked' => 1, 'days' => 40])->and($now['ideas'][0]['title'])->toBe('Answer 1 person.');
    app(Listings::class)->save($this->home, ['status' => 'sold'], null);
    expect($this->getJson("/listings/{$this->home->id}/helper")->json('ideas'))->toBe([]);
});

it('drafts a post without a hidden address or price, with AI and without', function (): void {
    app(Features::class)->change('assistant.tools', Audience::Everyone, 'test');
    $sent = [];
    $isOn = false;
    $this->mock(Writer::class, function ($writer) use (&$sent, &$isOn): void {
        $writer->shouldReceive('isReady')->andReturnUsing(function () use (&$isOn): bool {
            return $isOn;
        });
        $writer->shouldReceive('write')->andReturnUsing(function (string $rules, string $facts) use (&$sent): array {
            $sent[] = $facts;

            return ['text' => 'A 3 bedroom home in Lara.', 'in' => 1, 'out' => 1];
        });
    });
    foreach (['facebook', 'instagram', 'text'] as $where) {
        $plain = $this->actingAs($this->agent)->postJson("/listings/{$this->home->id}/helper/post", ['where' => $where])->assertOk()->json();
        expect($plain['byAi'])->toBeFalse()->and($plain['text'])->toContain('Lara')->not->toContain('Hidden')->not->toContain('712');
    }
    $isOn = true;
    $this->postJson("/listings/{$this->home->id}/helper/post", ['where' => 'facebook'])->assertJson(['byAi' => true, 'left' => 99]);
    $this->postJson("/listings/{$this->home->id}/helper/sum")->assertJson(['left' => 98]);
    $lead = ($this->asks)('Jo Citizen', ['message' => 'Hi, I am Jo, jo@example.com, 0412 345 678.']);
    $this->postJson("/leads/{$lead->id}/ai", ['how' => 'call'])->assertJson(['left' => 97]);
    expect(implode($sent))->not->toContain('Hidden')->not->toContain('712')->not->toContain('jo@example.com')->not->toContain('345 678');
});

it('asks agents if a tool saves time, once a day', function (): void {
    $this->actingAs($this->agent)->postJson('/assistant/saved-time', ['tool' => 'calls', 'good' => false])->assertOk();
    $this->postJson('/assistant/saved-time', ['tool' => 'calls', 'good' => true])->assertOk();
    $this->actingAs(staff())->get('/admin/ai/answers')->assertInertia(fn ($page) => $page->where('savesTime', ['good' => 1, 'total' => 1]));
});
