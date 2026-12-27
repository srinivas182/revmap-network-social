<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Sharing\InvitePicture;
use App\Modules\Sharing\Invites;
use App\Modules\Sharing\MoreInvites;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();

    foreach (['module.sharing', 'sharing.earn', 'sharing.invites', 'sharing.top', 'site.public'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->ana = User::factory()->create(['name' => 'Ana Bell']);
    app(Memberships::class)->join($this->ana, Role::Socialiser);
});

it('has twenty posts for each kind of reader, and none of them promises money or names a rival', function (): void {
    // First while nothing new is open: the first ten are always there, and no post talks about something that is Off.
    $before = Invites::all();
    expect(count($before))->toBeGreaterThanOrEqual(50)->toBeLessThan(100);

    foreach ([...array_unique(array_filter(array_column(array_merge(...array_values(MoreInvites::POSTS)), 6), fn (?string $one): bool => ! in_array($one, [null, 'relist'], true))), 'billing.on', 'billing.packages', 'module.sellers'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    expect(array_count_values(array_column(Invites::all(), 'who')))->toEqual(array_fill_keys(array_keys(Invites::WHO), 20));

    foreach (Invites::all() as $one) {
        $words = implode(' ', [$one['title'], $one['about'], ...Invites::texts($one['key'])]);
        expect($words)->not->toMatch('/\b(earn|income|profit|commission|get paid|guarantee|passive)/i')->not->toMatch('/\b(rea|domain|realestate\.com|rex|homely|mantis|soldly)\b/i')->not->toContain('{')
            ->and(mb_strlen($one['title']))->toBeLessThan(50)->and(mb_strlen($one['about']))->toBeLessThan(75)->and(MoreInvites::REASONS)->toHaveKey($one['reason']);
    }

    expect(array_unique(array_column(Invites::all(), 'title')))->toHaveCount(100)
        ->and(Invites::find('agents-21'))->toBeNull()->and(Invites::find('agents-0'))->toBeNull()->and(Invites::find('people-1'))->toBeNull();
});

it('always says the number of months that HQ has set, and is quiet while owners cannot buy', function (): void {
    $about = fn (): array => array_values(array_filter(Invites::all(), fn (array $one): bool => str_contains($one['title'].implode(' ', Invites::texts($one['key'])), 'months')));
    $page = fn (string $path): mixed => $this->get($path)->assertOk()->viewData('page')['props']['months'];
    expect($about())->toBe([])->and($page('/for/sellers'))->toBeNull();

    foreach (['billing.on', 'billing.packages', 'module.sellers', 'module.tools'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    app(Settings::class)->set('billing.owner-months', 9, 'test');
    expect($about())->not->toBe([])->and(implode(' ', Invites::texts($about()[0]['key'])))->toContain('9 months');
    expect([$page('/for/sellers'), $page('/agents'), $page('/prices')])->toBe([9, 9, 9]);
});

it('starts with the posts that fit the role', function (): void {
    $first = function (Role $role): string {
        app(Memberships::class)->join($one = User::factory()->create(), $role);
        DB::table('memberships')->where('user_id', $one->id)->update(['status' => 'active', 'approved_at' => now()]);

        return $this->actingAs($one)->get('/share/invite')->assertOk()->viewData('page')['props']['first'];
    };
    expect([$first(Role::Agent), $first(Role::Buyer), $first(Role::Community)])->toBe(['sellers', 'buyers', 'community']);
});

it('gives the words, the link and the pictures of a post', function (): void {
    $this->actingAs($this->ana)->get('/share/invite')->assertInertia(fn ($page) => $page->has('posts', count(Invites::all()))->has('who', 5)->has('reasons', 4));
    $kit = $this->postJson('/share/invite/buyers-1')->assertOk()->json();
    expect($kit['link'])->toContain('/s/')->and($kit['ad'])->toBeNull()->and($kit['texts']['facebook'])->toContain('shed');
    $this->get($kit['pictures']['story'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(getimagesizefromstring($this->get($kit['pictures']['wide'])->content()))->toMatchArray([0 => 1200, 1 => 630]);
    // Nobody can ask for another picture than the ones we made an address for.
    $this->get('/shares/invite/buyers-1/wide')->assertForbidden();
    $this->postJson('/share/invite/buyers-99')->assertNotFound();
    // The link leads to the page for buyers.
    $this->app['auth']->forgetGuards();
    $this->get((string) parse_url($kit['link'], PHP_URL_PATH), ['User-Agent' => 'Mozilla/5.0 Safari'])->assertRedirect('/for/buyers');
    // A mark only where money can come back: an agent or a seller pays, a buyer does not. And only while such a rule runs.
    app(Features::class)->change('rewards.on', Audience::Everyone, 'test');
    $mark = fn (string $post): ?string => $this->actingAs($this->ana)->postJson("/share/invite/{$post}")->json('ad');
    expect($mark('agents-1'))->toBeNull();
    payingRule('introducer');
    expect([$mark('agents-1'), $mark('sellers-1'), $mark('buyers-1'), $mark('community-1'), $mark('socialisers-1')])->toBe(['Ad', 'Ad', null, null, null]);
    expect($this->postJson('/share/invite/agents-1')->json('pictures.wide'))->toContain('ad=1')->and($this->postJson('/share/invite/buyers-1')->json('pictures.wide'))->not->toContain('ad=1');
    expect(strlen(app(InvitePicture::class)->make(Invites::find('socialisers-1'), 'square', true, 540)))->toBeGreaterThan(9000);
});

it('ranks sharers by people who came, and shows an agent only their own homes', function (): void {
    $agent = fn (string $name): User => tap(User::factory()->create(['name' => $name]), fn (User $one) => app(Memberships::class)->join($one, Role::Agent));
    [$mia, $noah] = [$agent('Mia Chen'), $agent('Noah Reid')];
    DB::table('memberships')->whereIn('user_id', [$mia->id, $noah->id])->update(['status' => 'active', 'approved_at' => now()]);
    $home = function (User $by, string $suburb): int {
        $one = Listing::query()->create(['agent_id' => $by->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => $suburb, 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'show_price' => true, 'beds' => 3, 'published_at' => now()->subDays(20)]);

        return app(Listings::class)->save($one->refresh(), ['headline' => 'Light'], null)->id;
    };
    [$first, $second] = [$home($mia, 'Geelong'), $home($noah, 'Lara')];
    $jo = User::factory()->create(['name' => 'Jo Hill']);
    $share = function (User $by, string $path, int $people, string $mark): void {
        $link = DB::table('share_links')->insertGetId(['token' => fake()->unique()->lexify('??????????'), 'user_id' => $by->id, 'path' => $path, 'title' => 'x', 'created_at' => now()]);

        foreach (range(1, $people) as $one) {
            DB::table('share_visits')->insert(['link_id' => $link, 'visitor' => hash('sha256', $mark.$one), 'day' => today()->toDateString(), 'created_at' => now()->subHour()]);
        }
    };
    $share($this->ana, "/property/1-bay-road-{$first}", 3, 'a');
    $share($jo, "/property/{$first}", 5, 'b');
    $share($jo, "/property/lara-{$second}", 9, 'c');
    $share($jo, '/for/buyers', 9, 'd');
    DB::table('share_steps')->insert(['listing_id' => $first, 'step' => 'asked', 'person' => 'lead:1', 'visitor' => hash('sha256', 'a1'), 'created_at' => now()]);

    $page = $this->actingAs($mia)->get('/top-sharers')->assertOk();
    expect(array_column($page->inertiaProps('people'), 'people', 'name'))->toBe(['Jo H.' => 5, 'Ana B.' => 3])->and(array_column($page->inertiaProps('people'), 'asked', 'name'))->toBe(['Jo H.' => 0, 'Ana B.' => 1])->and($page->inertiaProps('totals'))->toMatchArray(['people' => 8, 'homes' => 1])
        ->and($page->inertiaProps('homes.0.sharers.0.name'))->toBe('Jo H.')->and($page->inertiaProps('introducers'))->toBeNull();
    $this->actingAs($this->ana)->get('/top-sharers')->assertNotFound();
    $this->get('/admin/top-sharers')->assertNotFound();

    $boss = User::factory()->create();
    $boss->forceFill(['is_staff' => true])->save();
    User::factory()->create()->forceFill(['introduced_by' => $this->ana->id])->save();
    $all = $this->actingAs($boss)->withSession(['auth.confirmed_at' => time()])->get('/admin/top-sharers')->assertOk();
    expect($all->inertiaProps('people.0'))->toMatchArray(['name' => 'Jo H.', 'people' => 14, 'homes' => 2])->and($all->inertiaProps('introducers.0'))->toMatchArray(['name' => 'Ana Bell', 'people' => 1]);
    expect(array_column($this->get('/admin/top-sharers?suburb=Geelong')->inertiaProps('people'), 'people'))->toBe([5, 3]);
});

it('opens each place with the post in it after one press', function (): void {
    $to = fn (string $place): string => (string) $this->actingAs($this->ana)->get("/share/invite/agents-1/to/{$place}")->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($to('facebook'), PHP_URL_QUERY), $facebook);
    expect($to('facebook'))->toStartWith('https://www.facebook.com/sharer/')->and($facebook['u'])->toContain('/s/')->toContain('p=f')->toContain('c=agents-1');
    expect(rawurldecode($to('whatsapp')))->toStartWith('https://wa.me/?text=What if the buyer for your next listing')->toContain('p=w')->not->toContain('#');
    expect(rawurldecode($to('linkedin')))->toContain('#RealEstateAustralia')->and(rawurldecode($to('x')))->toContain('#RealEstateAustralia');
    $this->get('/share/invite/agents-1/to/myspace')->assertNotFound();
    $this->get('/share/invite/agents-99/to/x')->assertNotFound();
});

it('has a ready post for every place, short enough, with a letter for an email', function (): void {
    foreach (Invites::all() as $one) {
        $posts = Invites::posts($one['key'], 'Ad', 'Ana Bell');
        // X counts a link as 23 letters.
        expect(mb_strlen(str_replace('{link}', str_repeat('x', 23), $posts['x'])))->toBeLessThan(281)->and($posts['subject'])->toBe($one['title'])
            ->and($posts['email'])->toStartWith('Hi,')->toContain("Kind regards,\nAna Bell")->toEndWith('Ad')->not->toContain('#')->and($posts['whatsapp'])->toStartWith('Ad · ')->not->toContain('#')
            ->and(implode(' ', $posts))->not->toMatch('/\b(earn|income|profit|commission|get paid|guarantee|passive|reward)/i');
    }

    expect(Invites::posts('agents-1', null, 'Ana')['facebook'])->toStartWith('What if the buyer')->toContain('#RealEstateAustralia');
});

it('shows Facebook, WhatsApp and LinkedIn the picture and the words of that post, and sends people on', function (): void {
    $link = parse_url($this->actingAs($this->ana)->postJson('/share/invite/sellers-2')->json('link'), PHP_URL_PATH);
    $this->app['auth']->forgetGuards();

    foreach (['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', 'WhatsApp/2.23.20.0', 'LinkedInBot/1.0 (compatible; Mozilla/5.0)', 'Twitterbot/1.0'] as $robot) {
        $page = $this->get("{$link}?p=f&c=sellers-2", ['User-Agent' => $robot])->assertOk()->assertSee('og:title" content="See who looked at your home."', false)->assertSee('summary_large_image');
        preg_match('/og:image" content="([^"]+)"/', (string) $page->content(), $found);
        $this->get(html_entity_decode($found[1]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    expect(DB::table('share_visits')->count())->toBe(0);
    // A post of another page does not fit this link. The page speaks for itself.
    $this->get("{$link}?c=agents-1", ['User-Agent' => 'facebookexternalhit/1.1'])->assertRedirect('/for/sellers');
    // People inside the app of LinkedIn are people.
    $this->get("{$link}?p=l&c=sellers-2", ['User-Agent' => 'Mozilla/5.0 (iPhone) [LinkedInApp]/9.30'])->assertRedirect('/for/sellers');
    expect(DB::table('share_visits')->where('place', 'linkedin')->count())->toBe(1);
    // While someone may earn, the card says Ad.
    app(Features::class)->change('rewards.on', Audience::Everyone, 'test');
    payingRule('introducer');
    $this->get("{$link}?c=sellers-2", ['User-Agent' => 'WhatsApp/2.23.20.0'])->assertSee('Ad · See who looked');
});

it('gives a page without a photo the picture with our logo', function (): void {
    $this->get('/for/agents', ['User-Agent' => 'WhatsApp/2.2'])->assertOk()->assertSee('og:image" content="'.url('/share-picture.jpg'), false);
    expect(getimagesizefromstring($this->get('/share-picture.jpg')->assertOk()->content()))->toMatchArray([0 => 1200, 1 => 630]);
});
