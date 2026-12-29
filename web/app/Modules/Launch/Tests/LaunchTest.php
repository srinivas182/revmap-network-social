<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Launch\Board;
use App\Modules\Launch\Move;
use App\Modules\Launch\OldLinks;
use App\Modules\Launch\Pilot;
use App\Modules\Launch\PilotDay;
use App\Modules\Launch\TellMoved;
use App\Modules\Launch\Waves;
use App\Modules\Listings\Listing;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/** The few columns we read, in the shape of the old website. */
function oldSite(): void
{
    config(['database.connections.old' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'host' => 'test']]);
    DB::purge('old');
    $old = Schema::connection('old');
    $old->create('roles', fn (Blueprint $t) => [$t->id(), $t->string('name')]);
    $old->create('users', function (Blueprint $t): void {
        $t->id();
        array_map(fn (string $one) => $t->string($one)->nullable(), ['email', 'name', 'surname', 'phone', 'mobile_number', 'agency_name', 'company_name', 'company_abn', 'agent_type', 'promoter_code', 'account_status', 'created_at', 'deleted_at', 'password']);
        array_map(fn (string $one) => $t->integer($one)->default(0), ['is_agency', 'is_agency_owner', 'status', 'wallet_balance', 'held_balance']);
        array_map(fn (string $one) => $t->integer($one)->nullable(), ['role_id', 'agency_id', 'affiliate_id']);
    });
    $old->create('company_profiles', fn (Blueprint $t) => [$t->id(), $t->integer('user_id'), $t->string('company_name'), $t->string('company_abn')->nullable()]);
    $old->create('property_listing_types', fn (Blueprint $t) => [$t->id(), $t->string('name')]);
    $old->create('property_types', fn (Blueprint $t) => [$t->id(), $t->string('name')]);
    $old->create('property_sliders', fn (Blueprint $t) => [$t->id(), $t->integer('property_id'), $t->string('source_url')->nullable(), $t->string('image')->nullable(), $t->integer('sort_order')->nullable()]);
    $old->create('properties', function (Blueprint $t): void {
        $t->id();
        array_map(fn (string $one) => $t->string($one)->nullable(), ['slug', 'property_uniq_code', 'agency_id', 'agent_id', 'created_by', 'status', 'approve_by_admin', 'purpose', 'property_for', 'visibility', 'title', 'description', 'price', 'price_display', 'price_range', 'unit', 'street_number', 'street_name', 'suburb', 'state', 'postcode', 'addr_display', 'total_bedroom', 'total_bathroom', 'total_garage', 'total_land_area', 'land_area_unit', 'weekly_rent_price', 'bond_deposit', 'sale_price', 'display_sale_price', 'sold_date', 'xml_file_name', 'updated_at', 'created_at', 'listing_type_id', 'property_type_id']);
    });
    DB::connection('old')->table('roles')->insert([['id' => 1, 'name' => 'Agency'], ['id' => 2, 'name' => 'Agent'], ['id' => 3, 'name' => 'Socialiser'], ['id' => 4, 'name' => 'Super Admin']]);
    $person = ['status' => 1, 'account_status' => 'active', 'agent_type' => 'listing', 'password' => 'never read', 'created_at' => '2026-05-01 10:00:00', 'surname' => null, 'agency_id' => null, 'affiliate_id' => null, 'promoter_code' => null, 'is_agency_owner' => 0, 'wallet_balance' => 0];
    DB::connection('old')->table('users')->insert([
        [...$person, 'id' => 1, 'email' => 'Boss@Bay.test', 'name' => 'Ann', 'surname' => 'Bay', 'role_id' => 1, 'is_agency_owner' => 1],
        [...$person, 'id' => 2, 'email' => 'tom@bay.test', 'name' => 'Tom Hill', 'role_id' => 2, 'agency_id' => 1, 'affiliate_id' => 3],
        [...$person, 'id' => 3, 'email' => 'lou@example.test', 'name' => 'Lou', 'role_id' => 3, 'promoter_code' => 'LOU77', 'wallet_balance' => 12],
        [...$person, 'id' => 4, 'email' => 'admin@old.test', 'name' => 'Admin', 'role_id' => 4],
        [...$person, 'id' => 5, 'email' => 'not an email', 'name' => 'Nobody', 'role_id' => 3],
    ]);
    DB::connection('old')->table('company_profiles')->insert(['id' => 9, 'user_id' => 1, 'company_name' => 'Bay Homes', 'company_abn' => '51 824 753 556']);
    DB::connection('old')->table('property_listing_types')->insert(['id' => 1, 'name' => 'Residential']);
    DB::connection('old')->table('property_types')->insert(['id' => 1, 'name' => 'House']);
    $home = ['agency_id' => 1, 'agent_id' => 2, 'approve_by_admin' => 'approved', 'purpose' => 'Sale', 'listing_type_id' => 1, 'property_type_id' => 1, 'street_number' => '4', 'suburb' => 'Lara', 'state' => 'Victoria', 'postcode' => '3212', 'total_bedroom' => '3', 'created_at' => '2026-06-01 10:00:00', 'price' => null, 'sale_price' => null, 'sold_date' => null, 'title' => 'A home', 'description' => '<p>Big &amp; bright</p>'];
    DB::connection('old')->table('properties')->insert([
        [...$home, 'id' => 11, 'slug' => 'bay-road-lara', 'street_name' => 'Bay Road', 'status' => 'Active', 'price' => '$650,000'],
        [...$home, 'id' => 12, 'slug' => 'sold-one', 'street_name' => 'Shell Street', 'status' => 'Sold', 'sale_price' => '710000', 'sold_date' => '2026-08-02'],
        [...$home, 'id' => 13, 'slug' => 'gone', 'street_name' => 'Pier Street', 'status' => 'Deleted'],
        [...$home, 'id' => 14, 'slug' => 'cut-off', 'street_name' => 'Old Melbourne Highwa', 'status' => 'Draft', 'price' => '600k - 650k'],
    ]);
    DB::connection('old')->table('property_sliders')->insert(['property_id' => 11, 'source_url' => 'https://photos.example.com/1.jpg', 'image' => 'x.jpg', 'sort_order' => 1]);
}

it('practises without keeping anything, and then moves everything once', function (): void {
    Queue::fake();
    oldSite();
    $this->artisan('platform:move')->assertSuccessful();
    expect(User::query()->where('email', 'boss@bay.test')->exists())->toBeFalse()->and(DB::table('moved')->count())->toBe(0)->and(DB::table('old_links')->count())->toBe(0)->and(DB::table('launch_moves')->count())->toBe(1);
    // Moving for real asks for two good practices.
    $this->artisan('platform:move', ['--real' => true])->assertFailed();
    $this->artisan('platform:move')->assertSuccessful();
    $this->artisan('platform:move', ['--real' => true])->assertSuccessful();

    $report = DB::table('launch_moves')->latest('id')->first();
    expect((bool) $report->is_real)->toBeTrue()->and((bool) $report->ok)->toBeTrue()
        ->and(json_decode($report->counts, true))->toEqual(['people' => ['old' => 5, 'moved' => 3, 'here' => 0, 'left' => 2], 'agencies' => ['old' => 1, 'moved' => 1, 'here' => 0, 'left' => 0], 'homes' => ['old' => 4, 'moved' => 3, 'here' => 0, 'left' => 1]]);

    $boss = User::query()->where('email', 'boss@bay.test')->sole();
    $tom = User::query()->where('email', 'tom@bay.test')->sole();
    $agency = Agency::query()->sole();
    expect($agency->name)->toBe('Bay Homes')->and($agency->abn)->toBe('51824753556')->and($agency->owner_id)->toBe($boss->id)
        ->and($boss->password)->toBeNull()->and($boss->email_verified_at)->toBeNull()
        // An approval of the old site counts for nothing here.
        ->and(Membership::query()->where('user_id', $tom->id)->where('role', 'agent')->sole()->only(['agency_id', 'status']))->toBe(['agency_id' => $agency->id, 'status' => 'todo'])
        ->and($tom->introduced_by)->toBe(User::query()->where('email', 'lou@example.test')->sole()->id);

    $active = Listing::query()->where('external_id', 'old-11')->sole();
    $sold = Listing::query()->where('external_id', 'old-12')->sole();
    expect($active->only(['price', 'beds', 'state', 'agent_id', 'description']))->toBe(['price' => 650000, 'beds' => 3, 'state' => 'VIC', 'agent_id' => $tom->id, 'description' => 'Big & bright'])->and($active->status->value)->toBe('draft')->and($active->media()->count())->toBe(1)
        ->and($sold->status->value)->toBe('sold')->and($sold->sold_price)->toBe(710000)
        ->and(Listing::query()->where('external_id', 'old-14')->sole()->price)->toBeNull()
        ->and(implode(' ', Listing::query()->where('external_id', 'old-14')->sole()->notes))->toContain('cut it off');

    // A second time finds everything, and adds nothing.
    $again = app(Move::class)->run(true);
    expect($again['counts']['people'])->toBe(['old' => 5, 'moved' => 0, 'here' => 3, 'left' => 2])->and($again['counts']['homes']['moved'])->toBe(0)->and(User::query()->count())->toBe(3)->and(Listing::query()->count())->toBe(3);
});

it('leaves the old password, and never reads it', function (): void {
    expect(file_get_contents(app_path('Modules/Launch/OldSite.php')))->not->toContain('users.password')->not->toContain('tax_file')->not->toContain('bank_details');
});

it('sends old addresses to the right page, and leaves wrong ones alone', function (): void {
    Queue::fake();
    oldSite();
    app(Move::class)->run(true);
    $this->get('/register/LOU77')->assertNotFound();
    app(Features::class)->change('launch.old-links', Audience::Everyone, 'Test');
    app(Features::class)->change('site.public', Audience::Everyone, 'Test');

    $lou = User::query()->where('email', 'lou@example.test')->sole();
    $sold = Listing::query()->where('external_id', 'old-12')->sole();
    $this->get('/register/LOU77')->assertRedirect("/r/{$lou->share_code}")->assertStatus(301);
    $this->get('/property/sold-one/AB12CD34LOU77')->assertStatus(301)->assertRedirectContains("shell-street-lara-vic-3212-{$sold->id}");
    // A draft, and a home that did not come, lead to its suburb.
    $this->get('/property/bay-road-lara')->assertRedirect('/search?market=buy&places%5B0%5D=lara-vic-3212');
    $this->get('/property/gone')->assertRedirect('/search?market=buy&places%5B0%5D=lara-vic-3212');
    $this->get('/sold/Geelong-VIC-3220/house')->assertRedirect('/search?market=sold&places%5B0%5D=geelong-vic-3220');
    // Number 9 was the old page of the agency. Here 9 could be anyone.
    $this->get('/agency/9')->assertRedirect('/agents');
    $this->get('/about-us')->assertRedirect('/about');
    $this->get('/wp-login.php')->assertNotFound();
    $this->get('/admin/old-thing')->assertNotFound();
    expect(DB::table('old_links')->where('path', '/register/lou77')->value('uses'))->toBe(1);
    // Every page that an old one leads to is there, for a visitor or after signing in.
    foreach ((new ReflectionClassConstant(OldLinks::class, 'PAGES'))->getValue() as $from => $to) {
        expect([$from, $to, $this->get("/{$from}")->isRedirect()])->toBe([$from, $to, true]);
    }
});

it('tells each person once that we moved', function (): void {
    Queue::fake();
    oldSite();
    app(Move::class)->run(true);
    $sent = [];
    $post = Mockery::mock(Messenger::class);
    $post->shouldReceive('canEmail')->andReturn(true);
    $post->shouldReceive('email')->andReturnUsing(function (string $to) use (&$sent): void {
        $sent[] = $to;
    });
    (new TellMoved)->handle($post);
    (new TellMoved)->handle($post);
    sort($sent);
    expect($sent)->toBe(['boss@bay.test', 'lou@example.test', 'tom@bay.test']);
});

it('knows every switch, in one wave only', function (): void {
    $keys = array_merge(...array_column(Waves::ALL, 'keys'));
    expect(array_diff(array_keys(app(Features::class)->definitions()), $keys))->toBe([])->and(array_diff($keys, array_keys(app(Features::class)->definitions())))->toBe([])->and(count($keys))->toBe(count(array_unique($keys)));
});

it('opens a wave, asks why when it is early, and never what a lawyer must see', function (): void {
    $this->actingAs(staff())->withSession([EnsureRecentSignIn::SESSION => now()->getTimestamp()]);
    $on = fn (string $key): string => app(Features::class)->audience($key)->value;
    $this->post('/admin/launch/switches/first', ['to' => 'pilot'])->assertSessionHasNoErrors();
    expect($on('search.site'))->toBe('pilot')->and($on('rewards.on'))->toBe('off');
    $this->post('/admin/launch/switches/first', ['to' => 'everyone'])->assertSessionHasErrors('reason');
    expect($on('search.site'))->toBe('pilot');
    $this->post('/admin/launch/switches/first', ['to' => 'everyone', 'reason' => 'Wes agreed by phone'])->assertSessionHasNoErrors();
    expect($on('search.site'))->toBe('everyone');
    // Opening for the pilot again takes nothing away from others.
    $this->post('/admin/launch/switches/first', ['to' => 'pilot']);
    expect($on('search.site'))->toBe('everyone');
    $this->post('/admin/launch/switches/first', ['to' => 'off'])->assertSessionHasErrors('reason');
    $this->post('/admin/launch/switches/first', ['to' => 'off', 'reason' => 'Search is slow'])->assertSessionHasNoErrors();
    expect($on('search.site'))->toBe('off');
    $this->post('/admin/launch/switches/law', ['to' => 'everyone', 'reason' => 'Because I want to'])->assertNotFound();
    $this->post('/admin/launch/switches/safety', ['to' => 'everyone'])->assertSessionHasNoErrors();
    expect($on('access.was-this-you'))->toBe('everyone');
});

it('keeps who said that something is done', function (): void {
    $hq = staff();
    $this->actingAs($hq)->put('/admin/launch/steps/terms', ['done' => true, 'note' => 'Jane Law by email'])->assertSessionHasNoErrors();
    $this->put('/admin/launch/steps/stripe', ['done' => true])->assertNotFound();
    $line = fn (): array => collect(app(Board::class)->lines())->firstWhere('key', 'terms');
    expect($line())->toMatchArray(['done' => true, 'by' => $hq->name, 'note' => 'Jane Law by email', 'who' => 'Lawyer']);
    $this->put('/admin/launch/steps/terms', ['done' => false]);
    expect($line()['done'])->toBeFalse();
    $this->get('/admin/launch')->assertInertia(fn ($page) => $page->component('launch/index')->has('lines.0.words'));
    foreach (array_filter(array_unique(array_column(app(Board::class)->lines(), 'href'))) as $page) {
        expect([$page, $this->get($page)->getStatusCode()])->toBe([$page, 200]);
    }
});

it('takes a pilot agency from its first day to its yes', function (): void {
    $this->travelTo(now(Pilot::ZONE)->setTime(16, 0));
    $people = app(People::class);
    $boss = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Bay Homes', 'owner_id' => $boss->id]);
    $people->add($boss, Role::Agency, $agency, 'active');
    $hq = staff();
    $this->actingAs($boss)->get('/pilot')->assertNotFound();
    $this->actingAs($hq)->post('/admin/launch/pilot', ['agency' => $agency->id, 'from' => Pilot::today()])->assertSessionHasNoErrors();
    expect($boss->refresh()->is_pilot)->toBeTrue()->and(DB::table('alerts')->where(['user_id' => $boss->id, 'link' => '/pilot'])->count())->toBe(1);

    // Someone who joins later is in the pilot too.
    $new = User::factory()->create();
    $membership = $people->add($new, Role::Agent, $agency, 'waiting');
    $people->setStatus($membership, 'active');
    expect($new->refresh()->is_pilot)->toBeTrue();
    $people->setStatus($membership, 'ended');
    expect($new->refresh()->is_pilot)->toBeFalse();

    $this->actingAs($boss->refresh())->get('/dashboard')->assertInertia(fn ($page) => $page->where('tasks', fn ($tasks): bool => collect($tasks)->contains('title', 'How was today?')));
    $this->post('/pilot', ['mood' => 1])->assertSessionHasErrors('words');
    $this->post('/pilot', ['mood' => 1, 'words' => 'The photos were slow'])->assertSessionHasNoErrors();
    $this->post('/pilot', ['mood' => 2, 'words' => 'The photos were slow'])->assertSessionHasNoErrors();
    $day = PilotDay::query()->sole();
    expect($day->mood)->toBe(2)->and($day->before)->toHaveCount(1)->and($day->before[0]['mood'])->toBe(1);
    $this->actingAs($hq)->put("/admin/launch/pilot/days/{$day->id}", ['answer' => 'Mended this morning'])->assertSessionHasNoErrors();
    $this->actingAs($boss)->get('/pilot')->assertInertia(fn ($page) => $page->where('days.0.answer', 'Mended this morning')->where('mayAgree', true));

    $this->post('/pilot/agree', ['yes' => true]);
    expect(app(Pilot::class)->agreed())->toBe(1)->and(app(Pilot::class)->longest())->toBe(0);
    $this->travel(15)->days();
    expect(app(Pilot::class)->longest())->toBe(15);
    $this->artisan('launch:morning')->assertSuccessful();
    $this->actingAs($hq)->delete("/admin/launch/pilot/{$agency->id}");
    expect($boss->refresh()->is_pilot)->toBeFalse();
});
