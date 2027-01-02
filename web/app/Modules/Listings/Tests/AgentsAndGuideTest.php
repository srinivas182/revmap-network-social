<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Feeds\ReaXml;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\FetchGuide;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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

it('shows a second agent on the home, and the home with both agents', function (): void {
    $this->actingAs($this->second)->get("/listings/{$this->home->id}")->assertNotFound();
    $this->actingAs($this->first)->put("/listings/{$this->home->id}/agents", ['agents' => [$this->second->id, $this->rival->id, $this->first->id]])->assertRedirect();
    expect($this->home->refresh()->with_agents)->toBe([$this->second->id]);
    ($this->page)()->assertInertia(fn ($page) => $page->has('others', 1)->where('others.0.name', $this->second->name)->where('agent.name', $this->first->name));
    $this->actingAs($this->second)->get("/listings/{$this->home->id}")->assertOk();
    $lists = app(HomeLists::class);
    expect($lists->counts('agent', $this->second->id)['buy'])->toBe(1)->and($lists->counts('agent', $this->first->id)['buy'])->toBe(1)->and($lists->counts('agent', $this->rival->id)['buy'])->toBe(0);
    expect($lists->pick('', $this->second->id, null, 0, 9)['homes'])->toHaveCount(1)->and($lists->pick('', $this->second->id, null, 0, 9, true)['homes'])->toHaveCount(0);
});

it('puts the price guide on the page, replaces it, and takes it off', function (): void {
    $this->actingAs($this->first);
    $this->get("/listings/{$this->home->id}")->assertInertia(fn ($page) => $page->where('needsGuide', true));
    $send = fn (string $words) => $this->post("/listings/{$this->home->id}/guide", ['guide' => UploadedFile::fake()->createWithContent('Statement.pdf', "%PDF-1.4\n{$words}")]);
    $this->post("/listings/{$this->home->id}/guide", ['guide' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasErrors('guide');
    $send('one')->assertRedirect()->assertSessionHasNoErrors();
    $old = $this->home->refresh()->guide['path'];
    $link = '';
    ($this->page)()->assertInertia(function ($page) use (&$link): void {
        $link = $page->toArray()['props']['page']['guide']['link'];
    });
    $this->get($link)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $send('two');
    Storage::disk('media')->assertMissing($old);
    $this->actingAs($this->rival)->delete("/listings/{$this->home->id}/guide")->assertNotFound();
    // While it is online in Victoria it can be replaced, and not taken off.
    $this->actingAs($this->first)->delete("/listings/{$this->home->id}/guide")->assertSessionHasErrors('guide');
    $this->home->refresh()->update(['state' => 'NSW']);
    $this->delete("/listings/{$this->home->id}/guide")->assertSessionHasNoErrors();
    expect($this->home->refresh()->guide)->toBeNull();
    ($this->page)()->assertInertia(fn ($page) => $page->where('page.guide', null));
});

it('asks for the price guide only where the law does: Victoria, a home, for sale, by an agent', function (array $with, bool $isNeeded): void {
    $home = new Listing([...$this->home->only(['agency_id', 'agent_id', 'kind', 'category', 'street', 'suburb', 'state', 'postcode']), ...$with]);
    expect(in_array('guide', array_column($home->gaps(), 'field'), true))->toBe($isNeeded);
})->with([
    'an agent in Victoria' => [[], true], 'another state' => [['state' => 'NSW'], false], 'a rental' => [['is_rental' => true], false], 'an owner' => [['by_owner' => true], false], 'a shop' => [['kind' => 'commercial'], false],
    'from a CRM' => [['external_id' => 'E1', 'crm_status' => 'active'], false], 'with a guide' => [['guide' => ['place' => 'media', 'path' => 'a.pdf', 'name' => 'a.pdf', 'on' => '2027-01-02']], false],
]);

it('reads the colleagues and the price guide from a CRM file', function (): void {
    $xml = '<propertyList date="2026-12-26-10:00:00"><residential modTime="2026-12-26-10:00:00" status="current"><agentID>A1</agentID><uniqueID>U1</uniqueID><listingAgent id="1"><name>Ann</name><email>ann@x.test</email></listingAgent><listingAgent id="2"><name>Bob</name><email>bob@x.test</email></listingAgent><listingAgent id="3"/><headline>Hi</headline><category name="House"/><address display="yes"><street>Example Street</street><streetNumber>12</streetNumber><suburb>Lara</suburb><state>VIC</state><postcode>3212</postcode></address><media><attachment id="1" usage="statementOfInformation" url="https://files.test/soi.pdf" contentType="application/pdf"/></media></residential></propertyList>';
    $fields = null;
    foreach ((new ReflectionClass(ReaXml::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $method->getName() === 'read' && $fields = $method;
    }
    $node = simplexml_load_string($xml)->residential;
    $call = fn (string $name): array => (new ReflectionMethod(ReaXml::class, $name))->invoke(app(ReaXml::class), $node);
    expect($call('agent'))->toMatchArray(['crm_agent' => ['name' => 'Ann', 'email' => 'ann@x.test'], 'with_emails' => ['bob@x.test']])->and($call('guide'))->toBe(['guide_url' => 'https://files.test/soi.pdf']);
});

it('keeps only a real PDF from a CRM', function (): void {
    Http::fakeSequence('93.184.216.34/*')->push('<html>no</html>')->push('%PDF-1.4 yes');
    $fetch = fn () => app()->call([new FetchGuide($this->home->id, 'https://93.184.216.34/soi.pdf'), 'handle']);
    expect(fn () => $fetch())->toThrow(RuntimeException::class);
    $fetch();
    expect($this->home->refresh()->guide['source'])->toBe('https://93.184.216.34/soi.pdf');
});

it('lets the agency choose the main agent and the order of the others, and an agent only the others', function (): void {
    $third = User::factory()->create();
    app(People::class)->add($third, Role::Agent, Agency::query()->where('owner_id', $this->owner->id)->sole(), 'active');
    $put = fn (User $who, array $with) => $this->actingAs($who)->put("/listings/{$this->home->id}/agents", $with);
    $put($this->second, ['agents' => [], 'first' => $this->second->id])->assertNotFound();
    $put($this->owner, ['agents' => [], 'first' => $this->rival->id])->assertSessionHasErrors('first');
    $put($this->owner, ['agents' => [$third->id, $this->first->id], 'first' => $this->second->id])->assertSessionHasNoErrors();
    expect($this->home->refresh())->agent_id->toBe($this->second->id)->with_agents->toBe([$third->id, $this->first->id]);
});
