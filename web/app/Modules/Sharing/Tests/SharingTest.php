<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\People;
use App\Modules\Sharing\Contracts\Post;
use App\Modules\Sharing\MakeReel;
use App\Modules\Sharing\Picture;
use App\Modules\Sharing\Reel;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    // A Wednesday.
    $this->travelTo(CarbonImmutable::parse('2027-06-02 10:00', 'Australia/Melbourne'));
    Mail::fake();

    foreach (['module.sharing', 'sharing.earn', 'sharing.today', 'sharing.reels', 'site.public', 'rewards.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->agent = User::factory()->create(['name' => 'Mia Chen']);
    $this->ana = User::factory()->create(['name' => 'Ana']);
    $photo = imagecreatetruecolor(90, 60);
    imagefill($photo, 0, 0, (int) imagecolorallocate($photo, 200, 40, 40));
    ob_start();
    imagewebp($photo);
    $bytes = (string) ob_get_clean();
    $this->home = function (array $with = []) use ($bytes): Listing {
        $home = Listing::query()->create(['agent_id' => $this->agent->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'show_price' => true, 'beds' => 3, 'published_at' => now()->subDays(20), ...$with]);

        foreach (['m', 'l'] as $size) {
            $place = app(FileStore::class)->put("listings/{$home->id}/one-{$size}.webp", $bytes, 'image/webp');
        }

        $home->media()->create(['kind' => 'photo', 'source' => 'https://x.test/1.jpg', 'source_key' => (string) $home->id, 'position' => 0, 'status' => 'ready', 'place' => $place, 'path' => "listings/{$home->id}/one"]);

        // Search hears of it as it does when an agent saves it.
        return app(Listings::class)->save($home->refresh(), ['headline' => 'Light and space'], null)->refresh();
    };
    $this->today = fn (): array => array_column($this->actingAs($this->ana)->get('/share/homes')->assertOk()->inertiaProps('today'), 'words', 'kind');
});

it('says why today is a good day, and only what is true', function (): void {
    $new = ($this->home)(['published_at' => now()->subHours(3)]);
    ($this->home)()->visits()->createMany([['starts_at' => CarbonImmutable::parse('2027-06-05 10:00', 'Australia/Melbourne')->utc(), 'ends_at' => CarbonImmutable::parse('2027-06-05 10:30', 'Australia/Melbourne')->utc()]]);
    $down = ($this->home)();
    app(Listings::class)->save($down, ['price' => 610000], null);
    $up = ($this->home)(['suburb' => 'Lara']);
    app(Listings::class)->save($up, ['price' => 700000], null);
    ($this->home)(['auction_at' => CarbonImmutable::parse('2027-06-02 14:00', 'Australia/Melbourne')->utc()]);
    $sold = ($this->home)(['status' => 'sold', 'sold_on' => '2027-06-01', 'sold_price' => 655000, 'show_sold_price' => false]);
    ($this->home)(['held_at' => now(), 'published_at' => now()]);

    expect(($this->today)())->toEqualCanonicalizing(['new' => 'New on the market', 'open' => 'Open Saturday, 10:00 am to 10:30 am', 'price' => 'New price: $610,000', 'auction' => 'Auction today, 2:00 pm', 'sold' => 'Sold'])
        ->and($this->get('/share/homes')->content())->not->toContain('655,000');

    // The reason is on the post while it is true, and falls away by itself.
    $kit = fn (int $home, string $why) => $this->postJson("/share/{$home}", ['why' => $why])->assertOk()->json();
    expect($kit($new->id, 'new'))->toMatchArray(['tag' => 'New today'])->and($kit($new->id, 'new')['texts']['text'])->toStartWith('New on the market: ')->and($kit($up->id, 'price')['tag'])->toBeNull()->and($kit($new->id, 'auction')['tag'])->toBeNull();
    // The street of a sold home is on a post only after a yes from the seller.
    expect((string) json_encode($kit($sold->id, 'sold')['texts']))->toContain('Just sold: Geelong VIC')->not->toContain('Bay Road');
    DB::table('moment_homes')->insert(['listing_id' => $sold->id, 'may_address' => true, 'said_as' => 'agent', 'said_at' => now()]);
    expect($kit($sold->id, 'sold')['texts']['text'])->toContain('1 Bay Road');
    $this->postJson("/share/{$new->id}", ['why' => 'cheap'])->assertUnprocessable();
    app(Features::class)->change('sharing.today', Audience::Off, 'test');
    expect(($this->today)())->toBe([]);
});

it('counts the place a link was found, and a link without one just the same', function (): void {
    $home = ($this->home)();
    $link = $this->actingAs($this->ana)->postJson('/shares', ['path' => "/property/x-{$home->id}", 'title' => '1 Bay Road'])->json('link');
    $this->app['auth']->forgetGuards();

    foreach (['one' => '?p=w', 'two' => '?p=w', 'three' => '?p=q', 'four' => '', 'five' => '?p=zz', 'six' => '?p[]=w'] as $who => $end) {
        $this->withCredentials()->withCookie('sre_visitor', str_pad($who, 40, 'x'))->get(parse_url($link, PHP_URL_PATH).$end, ['User-Agent' => 'Mozilla/5.0 Safari'])->assertRedirect();
    }

    $page = $this->actingAs($this->ana)->get('/shares');
    expect(array_column($page->inertiaProps('places'), 'people', 'label'))->toEqualCanonicalizing(['Copied or not known' => 3, 'WhatsApp' => 2, 'QR code' => 1])->and($page->inertiaProps('people'))->toBe(6);
    $id = $page->inertiaProps('rows.0.id');
    payingRule();
    $this->get("/shares/{$id}/print")->assertInertia(fn ($page) => $page->where('ad', app(Settings::class)->get('sharing.ad'))->where('home.price', '$640,000')->where('link', $link));
    $this->actingAs($this->agent)->get("/shares/{$id}/print")->assertNotFound();
});

it('makes one reel for the same words, and not too many in a day', function (): void {
    Queue::fake([MakeReel::class]);
    app(Settings::class)->set('sharing.reels-day', 2, 'test');
    $homes = [($this->home)(), ($this->home)(), ($this->home)()];
    $ask = fn (int $at, User $by) => $this->actingAs($by)->postJson("/share/{$homes[$at]->id}/reel")->assertOk()->json('state');
    expect([$ask(0, $this->ana), $ask(0, $this->ana), $ask(1, $this->ana), $ask(2, $this->ana), $ask(2, $this->agent)])->toBe(['making', 'making', 'making', 'limit', 'making']);
    Queue::assertPushed(MakeReel::class, 3);
    Queue::assertPushedOn('reels', MakeReel::class);

    $films = 0;
    Process::fake(function (PendingProcess $run) use (&$films) {
        $films++;
        file_put_contents(collect($run->command)->last(), 'a film');

        return Process::result();
    });
    $job = Queue::pushed(MakeReel::class)->first();
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);
    expect($films)->toBe(1);
    $link = $this->actingAs($this->ana)->postJson("/share/{$homes[0]->id}/reel")->json('link');
    $this->app['auth']->forgetGuards();
    $this->get($link)->assertOk()->assertHeader('Content-Type', 'video/mp4');
    expect($this->get($link, ['Range' => 'bytes=0-0'])->getStatusCode())->toBe(206);
    $this->get(strtok($link, '?'))->assertForbidden();

    // Old ones go, also from the disk.
    [$place, $path] = [DB::table('share_reels')->where('state', 'ready')->value('place'), DB::table('share_reels')->where('state', 'ready')->value('path')];
    $this->travel(8)->days();
    $this->artisan('sharing:clock');
    expect(DB::table('share_reels')->count())->toBe(0)->and(rescue(fn () => app(FileStore::class)->get($place, $path), report: false))->toBeNull();
    $this->app['auth']->forgetGuards();
    app(Features::class)->change('sharing.reels', Audience::Off, 'test');
    expect($ask(0, $this->ana))->toBe('none');
});

it('makes a real film with sound, that a phone can play', function (): void {
    $home = ($this->home)();
    $film = app(Reel::class)->make(new Post(["/media/{$home->media[0]->place}/{$home->media[0]->path}-m.webp"], '$640,000', '1 Bay Road, Geelong', ['3 bed'], 'New today', true, 'bright'), 'socialrealestate.ai/s/abcdefghij');
    $file = tempnam(sys_get_temp_dir(), 'film');
    file_put_contents($file, $film);
    $about = Process::run(['ffprobe', '-v', 'error', '-show_entries', 'stream=codec_name,width,height,pix_fmt:format=duration', '-of', 'csv=p=0', $file])->output();
    expect($about)->toContain('h264,1080,1920,yuv420p')->toContain('aac')->toContain('9.0')->and(glob(storage_path('app/private/reels/*')))->toBe([]);
    unlink($file);
})->skip(fn (): bool => ! Process::run(['which', 'ffmpeg'])->successful(), 'ffmpeg is not here');

it('draws a picture in every shape, also without a photo', function (string $shape, int $width, int $height): void {
    $size = getimagesizefromstring(app(Picture::class)->make(new Post([''], '$2,000 raised', 'Lara Football Club', ['Thank you to everyone who helped'], 'Goal reached', true), $shape));
    expect([$size[0], $size[1]])->toBe([$width, $height]);
})->with([['square', 1080, 1080], ['story', 1080, 1920], ['wide', 1200, 630]]);

test('the link on the last picture of a reel is never cut off', function (string $link) {
    $image = imagecreatefromstring(app(Picture::class)->last(new Post(['/none'], 'Sold', '', [], null, true, 'bright'), $link, 1080, 1920));
    $blue = fn (int $x, int $y): bool => (imagecolorat($image, $x, $y) & 255) > 180 && (imagecolorat($image, $x, $y) >> 16 & 255) < 90;
    $top = collect(range(850, 1200))->first(fn (int $y): bool => $blue(100, $y));

    // The bar is only blue near both ends, so no letter touches them.
    foreach ([...range(94, 114), ...range(966, 986)] as $x) {
        foreach (range($top + 6, $top + 130, 4) as $y) {
            expect($blue($x, $y))->toBeTrue();
        }
    }
})->with(['socialrealestate.ai/s/WWWWWWWWWW', 'www.socialrealestate.ai/s/WmWmWmWmWm', 'staging.socialrealestate.com.au/s/WWWWWWWWWW']);

it('opens a home in each place, with its own picture in the card', function (): void {
    $home = ($this->home)(['published_at' => now()->subHours(3)]);
    $to = rawurldecode((string) $this->actingAs($this->ana)->get("/share/{$home->id}/to/whatsapp?why=new")->assertRedirect()->headers->get('Location'));
    expect($to)->toContain('This just came up in Geelong')->toContain('c=new');
    $link = parse_url($this->postJson("/share/{$home->id}")->json('link'), PHP_URL_PATH);
    $this->app['auth']->forgetGuards();
    $page = (string) $this->get("{$link}?p=f&c=new", ['User-Agent' => 'facebookexternalhit/1.1'])->assertOk()->assertSee('1 Bay Road')->content();
    preg_match('/og:image" content="([^"]+)"/', $page, $found);
    expect(getimagesizefromstring($this->get(html_entity_decode($found[1]))->assertOk()->content()))->toMatchArray([0 => 1200, 1 => 630]);
});

it('shows people who list homes their own first, and finds any other home by words or number', function (): void {
    $mine = ($this->home)();
    $sold = ($this->home)(['status' => 'sold', 'sold_on' => '2027-06-01', 'street' => 'Lake Street']);
    $other = User::factory()->create();
    $far = ($this->home)(['agent_id' => $other->id, 'street_number' => '27', 'street' => 'Hill Crescent', 'suburb' => 'Lara', 'postcode' => '3212']);
    app(Memberships::class)->join($this->agent, Role::Agent);
    DB::table('memberships')->where('user_id', $this->agent->id)->update(['status' => 'active']);
    $this->artisan('search:rebuild');
    $ids = fn (mixed $homes): array => array_column($homes, 'id');

    $page = $this->actingAs($this->agent)->get('/share/homes')->assertOk();
    // Homes for sale come before the one that is sold.
    expect($ids($page->inertiaProps('mine.homes')))->toBe([$mine->id, $sold->id])->and($ids($page->inertiaProps('fresh.homes')))->toBe([$far->id]);
    $find = fn (string $words, string $more = ''): array => $ids($this->getJson('/share/find?q='.rawurlencode($words).$more)->assertOk()->json('homes'));
    expect($find('hill'))->toBe([$far->id])->and($find('27 Hill Cres, Lara'))->toBe([$far->id])->and($find('3212'))->toBe([$far->id])->and($find("Property No. {$mine->id}")[0])->toBe($mine->id)
        ->and($find('lake'))->toBe([])->and($find('lake', '&mine=1'))->toBe([$sold->id])->and($find('hill', '&mine=1'))->toBe([])->and($find('%'))->toBe([]);

    // Everyone else starts with what is new.
    $this->actingAs($this->ana)->get('/share/homes')->assertInertia(fn ($page) => $page->where('mine', null)->has('fresh.homes', 2));
    $this->getJson('/share/find?mine=1')->assertNotFound();
    expect($this->getJson('/share/find?after=1')->json('homes'))->toHaveCount(1);
});

it('shows on the overview what sharing brought, and something to share next', function (): void {
    $home = ($this->home)([]);
    $this->artisan('search:rebuild');

    // Someone who never shared sees homes to start with, not only zeros.
    $this->actingAs($this->ana)->get('/share')->assertOk()->assertInertia(fn ($page) => $page->component('sharing/overview')->where('hasShared', false)->where('best', [])->where('places', [])->where('people', [])->has('days', 28)->has('next.0.home.id'));

    $link = parse_url($this->postJson("/share/{$home->id}")->assertOk()->json('link'), PHP_URL_PATH);
    auth()->logout();
    $this->get($link);
    $friend = User::factory()->create(['name' => 'Fay Friend', 'introduced_by' => $this->ana->id]);

    $this->actingAs($this->ana)->get('/share')->assertInertia(fn ($page) => $page->where('hasShared', true)->where('steps.opened', 1)->where('days.27.total', 1)->where('best.0.people', 1)->has('places', 1)->where('joined', 1)->where('joinedLately', 1)->where('people.0.id', $friend->id));

    // Older links with a home still open that home.
    $this->get("/share?home={$home->id}")->assertRedirect("/share/homes?home={$home->id}");
});

it('gives an agent the photos, words and link of a home for Canva', function (): void {
    app(Features::class)->change('sharing.canva', Audience::Everyone, 'test');
    app(People::class)->add($this->agent, Role::Agent, null, 'active');
    $home = ($this->home)(['published_at' => now()]);
    $this->actingAs($this->agent)->get('/share/canva')->assertInertia(fn ($page) => $page->component('sharing/canva')->has('homes', 1)->where('home', null));
    $this->get("/share/canva?home={$home->id}")->assertInertia(fn ($page) => $page->where('home.address', '1 Bay Road, Geelong VIC 3220')->has('home.photos', 1)->where('home.words', fn (string $words): bool => str_contains($words, '/s/')));
    // Only their own homes, and only for people who sell or let.
    $this->get('/share/canva?home=999999')->assertInertia(fn ($page) => $page->where('home', null));
    $this->actingAs($this->ana)->get('/share/canva')->assertNotFound();
});
