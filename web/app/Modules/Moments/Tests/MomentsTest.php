<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Groups\Group;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\Moments\Moment;
use App\Modules\People\People;
use App\Modules\Sellers\Seller;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-02 10:00', 'Australia/Melbourne'));
    Mail::fake();

    foreach (['module.moments', 'module.sharing', 'module.sellers', 'module.groups', 'sharing.reels', 'site.public', 'leads.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->agent = User::factory()->create(['name' => 'Mia Chen']);
    $this->agent->forceFill(['last_role' => (string) app(People::class)->add($this->agent, Role::Agent, null, 'active')->id])->save();
    [$this->ann, $this->bob, $this->sam] = [User::factory()->create(['name' => 'Ann Seller']), User::factory()->create(['name' => 'Bob Buyer']), User::factory()->create(['name' => 'Sam Sharer'])];
    $this->home = fn (array $with = []): Listing => Listing::query()->create(['agent_id' => $this->agent->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'published_at' => now()->subDays(20), ...$with]);
    $this->sells = fn (Listing $home) => Seller::query()->create(['listing_id' => $home->id, 'user_id' => $this->ann->id, 'email' => $this->ann->email, 'status' => 'active']);
    $this->sold = fn (Listing $home, array $with = []) => app(Listings::class)->save($home->refresh(), ['status' => Status::Sold, 'sold_on' => today()->toDateString(), 'sold_price' => 655000, 'show_sold_price' => false, ...$with], null);
    $this->kinds = fn (User $user): array => Moment::query()->where('user_id', $user->id)->orderBy('id')->pluck('kind')->map->value->all();
    $this->kit = fn (User $user, ?Moment $one = null) => $this->actingAs($user)->postJson('/moments/'.($one ?? Moment::query()->where('user_id', $user->id)->latest('id')->firstOrFail())->id.'/kit')->assertOk()->json();
});

it('congratulates the seller, the agent, the buyer and who brought the buyer, once each', function (): void {
    $home = ($this->home)();
    ($this->sells)($home);
    $link = DB::table('share_links')->insertGetId(['user_id' => $this->sam->id, 'path' => "/property/x-{$home->id}", 'token' => 'aaaaaaaaaa', 'title' => 'Home', 'created_at' => now()]);
    DB::table('share_visits')->insert(['link_id' => $link, 'visitor' => 'bobs-phone', 'day' => today()->toDateString(), 'created_at' => now()]);
    $board = Board::ofPerson($this->agent->id, 'home');
    $lead = Lead::query()->create(['board' => $board, 'stage_id' => Board::stages($board)->firstOrFail()->id, 'agent_id' => $this->agent->id, 'person_id' => $this->bob->id, 'kind' => 'home', 'subject_id' => $home->id, 'about' => 'x', 'name' => 'Bob', 'email' => 'bob@example.test', 'agreed' => 'Yes', 'wants' => [], 'reasons' => [], 'moved_at' => now()]);
    DB::table('share_steps')->insert(['listing_id' => $home->id, 'step' => 'asked', 'person' => "lead:{$lead->id}", 'user_id' => $this->bob->id, 'visitor' => 'bobs-phone', 'created_at' => now()]);
    ($this->sold)($home);
    expect([($this->kinds)($this->ann), ($this->kinds)($this->agent), ($this->kinds)($this->bob), ($this->kinds)($this->sam)])->toBe([['sold'], ['sold'], [], []]);

    // The agent says who bought it, some days later.
    $stage = fn (string $kind) => $this->actingAs($this->agent)->put("/leads/{$lead->id}/stage", ['stage' => Board::stages($board)->firstWhere('kind', $kind)->id])->assertSessionHasNoErrors();
    $stage('won');
    expect([($this->kinds)($this->bob), ($this->kinds)($this->sam), ($this->kinds)($this->ann)])->toBe([['bought'], ['brought'], ['sold']]);
    // It was somebody else after all.
    $stage('open');
    expect([($this->kinds)($this->bob), ($this->kinds)($this->sam)])->toBe([[], []]);
});

it('never shows a price that is not public, or an address before the seller agrees', function (): void {
    $home = ($this->home)();
    ($this->sells)($home);
    ($this->sold)($home);
    $all = fn (User $user): string => (string) json_encode(($this->kit)($user)).(string) json_encode($this->actingAs($user)->get('/moments')->inertiaProps('moments'));
    expect($all($this->agent))->toContain('Geelong')->not->toContain('Bay Road')->not->toContain('655000')->not->toContain('655,000')->and($all($this->ann))->not->toContain('1 Bay Road');

    // The seller is on SRE, so the agent cannot answer for them.
    $of = fn (User $user): Moment => Moment::query()->where('user_id', $user->id)->sole();
    $this->actingAs($this->agent)->post("/moments/{$of($this->agent)->id}/address", ['may' => true])->assertForbidden();
    $this->actingAs($this->bob)->post("/moments/{$of($this->ann)->id}/address", ['may' => true])->assertNotFound();
    $this->actingAs($this->ann)->post("/moments/{$of($this->ann)->id}/address", ['may' => true])->assertSessionHasNoErrors();
    expect($all($this->agent))->toContain('1 Bay Road');
    $this->actingAs($this->ann)->post("/moments/{$of($this->ann)->id}/address", ['may' => false]);
    expect($all($this->agent))->not->toContain('Bay Road');

    app(Listings::class)->save($home->refresh(), ['show_sold_price' => true], null);
    expect($all($this->agent))->toContain('Just sold in Geelong VIC for $655,000');
});

it('lets the agent write the answer of a seller who is not on SRE, until that seller comes', function (): void {
    $home = ($this->home)();
    ($this->sold)($home);
    $one = Moment::query()->where('user_id', $this->agent->id)->sole();
    $this->actingAs($this->agent)->post("/moments/{$one->id}/address", ['may' => true])->assertSessionHasNoErrors();
    expect(($this->kit)($this->agent)['texts']['facebook'])->toContain('1 Bay Road');
    ($this->sells)($home);
    expect(($this->kit)($this->agent)['texts']['facebook'])->not->toContain('Bay Road');
});

it('finds the good days: listed, first open home, many saves, auction, leased, a goal and a month', function (): void {
    app(Settings::class)->set('moments.saves', 5, 'test');
    app(Listings::class)->save(($this->home)(['status' => 'draft', 'published_at' => null]), ['status' => Status::Active, 'published_at' => now()], null);
    $open = ($this->home)();
    $open->visits()->create(['starts_at' => now()->addHours(4), 'ends_at' => now()->addHours(5)]);
    $second = ($this->home)();
    $second->visits()->createMany([['starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHour()], ['starts_at' => now()->addHours(4), 'ends_at' => now()->addHours(5)]]);
    ($this->home)(['auction_at' => now()->addHours(3)]);
    app(Listings::class)->save(($this->home)(['is_rental' => true, 'rent_week' => 500]), ['status' => Status::Let, 'sold_on' => '2027-06-02'], null);

    foreach (User::factory()->count(5)->create() as $fan) {
        DB::table('saved_homes')->insert(['folder_id' => DB::table('saved_folders')->insertGetId(['user_id' => $fan->id, 'name' => 'Mine', 'token' => str()->random(20), 'created_at' => now(), 'updated_at' => now()]), 'listing_id' => $second->id, 'created_at' => now()]);
    }

    $account = User::factory()->create();
    $account->forceFill(['is_group' => true])->save();
    $group = Group::query()->create(['account_id' => $account->id, 'legal_name' => 'Lara Football Club', 'abn' => '51824753556', 'name' => 'Lara Football Club', 'status' => 'live', 'live_at' => now(), 'page' => ['cause' => 'New lights', 'aim' => null, 'goal' => 100000, 'suburb' => 'Lara', 'picture' => null]]);
    $group->people()->create(['user_id' => $this->sam->id, 'role' => 'manager', 'status' => 'active', 'is_first' => true, 'since' => now()]);
    $this->artisan('moments:day');
    expect(($this->kinds)($this->sam))->toBe([]);
    app(Ledger::class)->stand('test:1', [new Balance(Account::Ready, 100000, $account->id, 'Raised'), new Balance(Account::Sre, -100000)], 'in', 'Raised');
    $this->artisan('moments:day');
    $this->artisan('moments:day');
    expect(($this->kinds)($this->agent))->toEqualCanonicalizing(['listed', 'leased', 'open', 'auction', 'saves'])->and(($this->kinds)($this->sam))->toBe(['goal'])->and(($this->kit)($this->sam)['texts']['text'])->toBe('Lara Football Club reached its goal of $1,000. Thank you for helping.');

    $this->travelTo(CarbonImmutable::parse('2027-07-01 08:00', 'Australia/Melbourne'));
    $this->artisan('moments:day');
    $month = Moment::query()->where(['user_id' => $this->agent->id, 'kind' => 'month'])->sole();
    expect($month->data)->toMatchArray(['sold' => 0, 'let' => 1, 'month' => 'June 2027'])->and(($this->kit)($this->agent, $month)['title'])->toBe('Your June 2027');
});

it('comes once, and each kind can be switched off', function (): void {
    ($this->sold)(($this->home)());
    $fresh = fn () => $this->actingAs($this->agent)->get('/alerts')->inertiaProps('moment');
    $one = $fresh();
    expect($one['title'])->toBe('You sold a home');
    $this->postJson("/moments/{$one['id']}/seen")->assertOk();
    expect($fresh())->toBeNull();
    $this->actingAs($this->bob)->postJson("/moments/{$one['id']}/seen")->assertNotFound();
    $this->postJson("/moments/{$one['id']}/reel")->assertNotFound();

    $this->actingAs($this->agent)->put('/moments/choices', ['off' => ['sold']])->assertSessionHasNoErrors();
    ($this->sold)(($this->home)());
    expect(($this->kinds)($this->agent))->toBe(['sold']);
    $this->put('/moments/choices', ['off' => ['nothing']])->assertSessionHasErrors();
    $this->put('/moments/choices', ['off' => []]);

    // The next good news waits a while, so nobody closes five pop-ups in a row.
    ($this->sold)(($this->home)(['street_number' => '20']));
    expect($fresh())->toBeNull();
    $this->travel(4)->hours();
    expect($fresh()['title'])->toBe('You sold a home');

    // A CRM that brings many homes in one night.
    foreach (range(1, 9) as $at) {
        ($this->sold)(($this->home)(['street_number' => (string) $at]));
    }

    expect(count(($this->kinds)($this->agent)))->toBe(5);
    app(Features::class)->change('module.moments', Audience::Off, 'test');
    $this->get('/moments')->assertNotFound();
    expect($fresh())->toBeNull();
});

it('gives a picture and a reel link to the person it is for', function (): void {
    ($this->sold)(($this->home)());
    $kit = ($this->kit)($this->agent);
    expect($kit)->toMatchArray(['tag' => 'Just sold', 'reel' => true, 'ad' => null])->and($kit['link'])->toContain('/s/');
    $this->app['auth']->forgetGuards();
    $this->get($kit['pictures']['story'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(strtok($kit['pictures']['story'], '?'))->assertForbidden();
});

it('gives the share window everything it shows', function (): void {
    ($this->sells)($home = ($this->home)());
    ($this->sold)($home);
    $kit = ($this->kit)($this->agent);
    expect($kit)->toHaveKeys(['link', 'title', 'texts', 'pictures', 'posts'])->and($kit['posts'])->toHaveKeys(['facebook', 'instagram', 'linkedin', 'x', 'whatsapp', 'text', 'email', 'subject'])->and($kit['posts']['whatsapp'])->toContain('{link}');
});
