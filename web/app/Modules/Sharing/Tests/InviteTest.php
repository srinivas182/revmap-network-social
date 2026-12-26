<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Sharing\InvitePicture;
use App\Modules\Sharing\Invites;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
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

it('has ten posts for each role, and none of them promises money', function (): void {
    expect(array_count_values(array_column(Invites::all(), 'who')))->toBe(array_fill_keys(array_keys(Invites::WHO), 10));

    foreach (Invites::all() as $one) {
        $words = implode(' ', [$one['title'], $one['about'], ...Invites::texts($one['key'])]);
        expect($words)->not->toMatch('/\\b(earn|income|profit|commission|get paid|guarantee|passive)/i')->and(mb_strlen($one['title']))->toBeLessThan(50)->and(mb_strlen($one['about']))->toBeLessThan(75);
    }

    expect(Invites::find('agents-11'))->toBeNull()->and(Invites::find('agents-0'))->toBeNull()->and(Invites::find('people-1'))->toBeNull();
});

it('gives the words, the link and the pictures of a post', function (): void {
    $this->actingAs($this->ana)->get('/share/invite')->assertInertia(fn ($page) => $page->has('posts', 50)->has('who', 5));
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
    // While rewards are on, the picture and the words say that it is an ad.
    app(Features::class)->change('rewards.on', Audience::Everyone, 'test');
    $kit = $this->actingAs($this->ana)->postJson('/share/invite/buyers-1')->json();
    expect($kit['ad'])->toStartWith('Ad')->and($kit['pictures']['wide'])->toContain('ad=1');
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
