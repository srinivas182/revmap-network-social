<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\AgentProfile;
use App\Modules\People\People;
use App\Modules\Site\Player;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::fake();
    foreach (['site.public', 'search.site'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    DB::table('place_suburbs')->insert(['slug' => 'geelong-vic-3220', 'name' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'lat' => -38.15, 'lng' => 144.36, 'homes' => 100]);
    $this->home = fn (array $more = []): Listing => app(Listings::class)->save(new Listing(['agency_id' => $this->agency->id, 'agent_id' => $this->owner->id]), ['kind' => 'residential', 'is_rental' => false, 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 700000, 'beds' => 3, 'headline' => 'Near the </script><b>water</b>', 'features' => [], ...$more], null);
    $this->path = fn (Listing $home): string => "/property/1-bay-road-geelong-vic-3220-{$home->id}";
});

it('keeps the opening page and lets no robot in while the site is off', function (): void {
    app(Features::class)->change('site.public', Audience::Off, 'test');
    $this->get('/')->assertInertia(fn ($page) => $page->component('welcome'));
    $this->get('/agents')->assertNotFound();
    expect($this->get('/robots.txt')->getContent())->toContain("Disallow: /\n");
    // People agree to these when they join, so they are always open.
    $this->get('/terms-and-conditions')->assertOk()->assertSee('Terms of Use');
    $this->get('/privacy-policy')->assertOk();
});

it('lets no robot into a test server, also when the site is open', function (): void {
    config(['app.env' => 'staging']);
    expect($this->get('/robots.txt')->getContent())->toEndWith("Allow: /\n\nUser-agent: *\nDisallow: /\n")->toContain('facebookexternalhit');
    $this->get('/llms.txt')->assertNotFound();
    $this->get('/sitemap.xml')->assertNotFound();
    $this->get('/')->assertOk();
});

it('shows a home at one address, with facts a robot can read and nothing it could run', function (): void {
    $home = ($this->home)(['video_url' => 'https://youtu.be/abcdefghijk']);
    $answer = $this->get(($this->path)($home))->assertOk()->assertInertia(fn ($page) => $page->component('site/property')->where('home.address', '1 Bay Road, Geelong VIC 3220')->where('page.video.frame', 'https://www.youtube-nocookie.com/embed/abcdefghijk?autoplay=1&rel=0')->where('place', null)->where('agent.name', 'Olivia Owner'));
    $answer->assertSee('RealEstateListing', false)->assertDontSee('</script><b>', false);
    expect($answer->headers->get('Content-Security-Policy'))->toContain('frame-src https://www.youtube-nocookie.com https://player.vimeo.com https://my.matterport.com;');

    $this->get("/property/{$home->id}")->assertRedirect(($this->path)($home))->assertStatus(301);
    $this->get("/property/old-words-{$home->id}")->assertStatus(301);
});

it('never tells more than the agent chose to show', function (): void {
    $home = ($this->home)(['show_address' => false, 'show_price' => false]);
    $answer = $this->get("/property/{$home->id}");
    $page = $this->get((string) $answer->headers->get('Location'))->assertOk();
    $page->assertDontSee('Bay Road')->assertDontSee('700000')->assertInertia(fn ($page) => $page->where('place', null)->where('schools', ['zoned' => [], 'near' => []]));
});

it('says so when a home has gone, and keeps it out of search engines', function (): void {
    $home = ($this->home)(['status' => 'draft']);
    $this->get("/property/{$home->id}")->assertOk()->assertInertia(fn ($page) => $page->component('site/gone'))->assertSee('noindex')->assertDontSee('Bay Road');
});

it('shows agents, agencies and suburbs, and only those who are active', function (): void {
    ($this->home)();
    $this->get('/')->assertInertia(fn ($page) => $page->component('site/home'));
    $this->get("/agent/olivia-owner-{$this->owner->id}")->assertInertia(fn ($page) => $page->where('counts.buy', 1)->has('homes', 1));
    $this->get("/agent/x-{$this->owner->id}")->assertStatus(301);
    $this->get("/agency/bay-realty-{$this->agency->id}")->assertInertia(fn ($page) => $page->has('team', 1)->has('homes', 1));
    $this->get('/agents?q=olivia')->assertInertia(fn ($page) => $page->has('agents', 1)->where('agents.0.live', 1)->where('agents.0.liveIn', 1)->where('kind', 'sales')->where('order', 'new'));
    $this->get('/agents?show=buyers')->assertInertia(fn ($page) => $page->has('agents', 0)->where('kind', 'buyers'));
    $this->get('/agents?show=agencies&order=a-z')->assertInertia(fn ($page) => $page->has('agents.0.people'));
    $this->get('/agents?show=nothing&order=;')->assertOk();
    $this->get('/suburb/geelong-vic-3220')->assertInertia(fn ($page) => $page->where('numbers.buy', 1)->where('numbers.asking', null)->has('agents', 1));
    $this->get('/suburb/nowhere-vic-3999')->assertNotFound();

    DB::table('memberships')->update(['status' => 'removed']);
    $this->get("/agent/olivia-owner-{$this->owner->id}")->assertNotFound();
    $this->get("/agency/bay-realty-{$this->agency->id}")->assertNotFound();
});

it('lists every public page for search engines', function (): void {
    $home = ($this->home)();
    $this->get('/sitemap.xml')->assertOk()->assertSee('/sitemaps/homes-0.xml');
    $this->get('/sitemaps/homes-0.xml')->assertSee(($this->path)($home));
    $this->get('/sitemaps/people.xml')->assertSee("/agent/olivia-owner-{$this->owner->id}");
    $this->get('/sitemaps/pages.xml')->assertSee('/suburb/geelong-vic-3220')->assertSee('/for/agents');
    $this->get('/robots.txt')->assertSee('Sitemap: ');
    $this->get('/llms.txt')->assertOk();
});

it('lets Admin change a page, keeps every version and takes out unsafe code', function (): void {
    $this->actingAs(staff())->put('/admin/pages/privacy-policy', ['title' => 'Privacy', 'body' => "## Ours\n\n<script>alert(1)</script> Write to {email}. [bad](javascript:alert(1)) and more words."])->assertSessionHasNoErrors();
    $this->put('/admin/pages/privacy-policy', ['title' => 'Privacy', 'body' => "## Ours\n\n<img src=x onerror=alert(1)> Write to {email}. [bad](javascript:alert(1)) and more words."]);
    expect(DB::table('site_pages')->count())->toBe(2);
    $html = '';
    $this->get('/privacy-policy')->assertInertia(function ($page) use (&$html) {
        $html = $page->toArray()['props']['html'];

        return $page->where('title', 'Privacy');
    });
    expect($html)->toContain('<h2>Ours</h2>')->toContain('mailto:')->not->toContain('onerror')->not->toContain('javascript:');
    $this->get('/admin/pages')->assertOk();
    $this->get('/admin/pages/about')->assertOk();
    $this->actingAs(User::factory()->create())->put('/admin/pages/about', [])->assertNotFound();
});

it('allows only players it knows', function (?string $link, ?string $frame): void {
    expect(Player::from($link)['frame'] ?? null)->toBe($frame);
})->with([
    ['https://www.youtube.com/watch?v=abcdefghijk&t=3', 'https://www.youtube-nocookie.com/embed/abcdefghijk?autoplay=1&rel=0'], ['https://vimeo.com/123456789/abcdef12', 'https://player.vimeo.com/video/123456789?autoplay=1&dnt=1&h=abcdef12'],
    ['https://my.matterport.com/show/?m=AbCdEf12345', 'https://my.matterport.com/show/?m=AbCdEf12345&play=1'], ['https://evil.example.test/watch?v=abcdefghijk', null], ['https://youtube.com.evil.example.test/watch?v=abcdefghijk', null], ['javascript:alert(1)', null], [null, null],
]);

it('says what a home costs to buy, and not for a shop or a rental', function (): void {
    $costs = fn (array $more): bool => $this->followingRedirects()->get(($this->path)(($this->home)($more)))->assertOk()->inertiaProps('costs');
    expect($costs([]))->toBeTrue()->and($costs(['street_number' => '2', 'is_rental' => true]))->toBeFalse()->and($costs(['street_number' => '3', 'kind' => 'commercial', 'category' => 'Retail']))->toBeFalse();
});

it('shows agents by what they told us they work with', function (): void {
    $add = function (string $name, ?array $fields): int {
        $one = User::factory()->create(['name' => $name]);
        app(People::class)->add($one, Role::Agent, $this->agency, 'active');
        $fields === null || AgentProfile::query()->updateOrCreate(['user_id' => $one->id], ['works_in' => $fields]);

        return $one->id;
    };
    $shop = $add('Cara Commercial', ['commercial']);
    $both = $add('Ray Rural', ['rural', 'residential']);
    $names = fn (string $address): array => collect($this->get($address)->assertOk()->inertiaProps('agents'))->pluck('name')->sort()->values()->all();
    expect($names('/agents?field=commercial'))->toBe(['Cara Commercial'])->and($names('/agents?field=rural'))->toBe(['Ray Rural'])
        // Olivia was never asked, and counts as residential.
        ->and($names('/agents?field=residential'))->toBe(['Olivia Owner', 'Ray Rural'])->and($names('/agents'))->toHaveCount(3)
        ->and($names('/agents?field=boats'))->toHaveCount(3)->and($names('/agents?field=rural&q=cara'))->toBe([]);
    // An agency does what its people do.
    expect($names('/agents?field=rural&show=agencies'))->toBe(['Bay Realty']);
    AgentProfile::query()->whereKey($both)->update(['works_in' => json_encode(['residential'])]);
    expect($names('/agents?field=rural&show=agencies'))->toBe([]);
    // In one suburb too.
    ($this->home)(['agent_id' => $shop]);
    ($this->home)();
    expect($names('/agents?suburb=geelong-vic-3220&field=commercial'))->toBe(['Cara Commercial'])->and($names('/agents?suburb=geelong-vic-3220&field=rural'))->toBe([]);
    $this->get('/agents?suburb=geelong-vic-3220&field=commercial')->assertInertia(fn ($page) => $page->where('field', 'commercial')->where('place', 'geelong-vic-3220')->where('agents.0.worksIn', ['Commercial']));
});

it('lets the agent take the cost to buy off one home, or off all', function (): void {
    $home = ($this->home)();
    $costs = fn (bool $is) => $this->get(($this->path)($home))->assertInertia(fn ($page) => $page->where('costs', $is));
    $costs(true);
    $this->actingAs($this->owner)->put("/listings/{$home->id}", ['show_costs' => false])->assertSessionHasNoErrors();
    $costs(false);
    $this->put("/listings/{$home->id}", ['show_costs' => true]);
    $costs(true);
    $this->post('/profile', ['is_shown' => true, 'show_costs' => false])->assertSessionHasNoErrors();
    $costs(false);
});

it('speaks of stays only while they are open', function (): void {
    app(Features::class)->change('module.stays', Audience::Off, 'test');
    $this->get('/for/stays')->assertNotFound();
    $this->get('/')->assertInertia(fn ($page) => $page->where('stays', false));
    app(Features::class)->change('module.stays', Audience::Everyone, 'test');
    $this->get('/for/stays')->assertOk()->assertInertia(fn ($page) => $page->where('who', 'stays'));
    $this->get('/')->assertInertia(fn ($page) => $page->where('stays', true));
    $this->get('/faqs')->assertSee('What does Social Real Estate do, and what not?');
});
