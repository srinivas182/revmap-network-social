<?php

declare(strict_types=1);

namespace App\Modules\Feeds\Tests;

use App\Models\User;
use App\Modules\Feeds\Connection;
use App\Modules\Feeds\Soldly;
use App\Modules\Feeds\SoldlyAccount;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\MakePhoto;
use App\Modules\Listings\Status;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Stands in for Soldly, with its own rules: a refresh token works once, and a second use ends everything. */
final class FakeSoldly
{
    /** @var array<string, array<string, mixed>> */
    public array $homes = [];

    /** @var list<string> */
    public array $changes = [];

    /** @var list<array{string, array<string, mixed>}> */
    public array $calls = [];

    /** @var array<string, bool> refresh token => used */
    public array $refresh = [];

    public ?string $token = null;

    /** @var array{int, array<string, mixed>, array<string, string>}|null */
    public ?array $trouble = null;

    public int $n = 0;

    public string $type = 'agency';

    public string $challenge = '';

    /** @return array<string, mixed> */
    public static function home(string $id, array $with = []): array
    {
        return array_replace_recursive([
            'id' => $id, 'status' => 'active', 'updated_at' => '2027-02-01T00:00:00+00:00', 'listing_type' => 'sale', 'category' => 'residential', 'property_type' => 'duplex_semi_detached', 'property_type_label' => 'Duplex or semi-detached', 'headline' => 'Light by the river', 'description' => 'Sun fills the kitchen.<br>Two living rooms &amp; a garden.',
            'price' => ['display' => '$640,000 to $680,000', 'from' => 640000, 'to' => 680000, 'rent_per_week' => null, 'sale_method' => 'private_treaty', 'auction_at' => null, 'sold_price' => null, 'sold_at' => null],
            'address' => ['display' => "{$id} Bay Road, Geelong VIC 3220", 'street_shown' => true, 'unit_number' => null, 'street_number' => $id, 'street_name' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'latitude' => null, 'longitude' => null],
            'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'land_area' => ['value' => 0.05, 'unit' => 'hectare'], 'building_area' => null, 'features' => ['swimming_pool', 'solar_hot_water'], 'photos' => [['url' => "https://homes.soldly.com.au/p/{$id}.jpg", 'alt' => '', 'digitally_altered' => false]], 'floor_plans' => [['url' => 'https://homes.soldly.com.au/f.pdf', 'pdf' => true]],
            'video_url' => null, 'virtual_tour_url' => null, 'agency' => ['name' => 'Bay Realty'], 'private_sale' => false, 'agents' => [['id' => 'mia', 'name' => 'Mia Chen', 'phone' => '0400 000 000']],
            'inspections' => [['id' => '1', 'type' => 'open_home', 'starts_at' => '2027-02-06T00:00:00+00:00', 'ends_at' => '2027-02-06T00:30:00+00:00', 'cancelled' => false], ['id' => '2', 'type' => 'private', 'starts_at' => '2027-02-07T00:00:00+00:00', 'ends_at' => '2027-02-07T00:30:00+00:00', 'cancelled' => false]],
        ], $with);
    }

    public function __invoke(Request $request): PromiseInterface
    {
        $path = Str::after((string) parse_url($request->url(), PHP_URL_PATH), '/api/v2/');
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $this->calls[] = [$path, $request->method() === 'POST' ? $request->data() : $query];

        if (! str_starts_with($request->url(), 'https://soldsolo.com.au/')) {
            return Http::response('', 404);
        }

        if ($path === 'oauth/token') {
            return $this->tokens($request->data());
        }

        if ($this->trouble !== null) {
            return Http::response($this->trouble[1], $this->trouble[0], $this->trouble[2]);
        }

        if ($path !== 'oauth/revoke' && $request->header('Authorization')[0] !== "Bearer {$this->token}") {
            return Http::response(['code' => 'token_expired'], 401);
        }

        return match (true) {
            $path === 'enquiries' => Http::response(['data' => []], 201),
            $path === 'agents' => Http::response(['data' => [['id' => 'mia', 'email' => 'mia@example.test']]]),
            // Two on a page, so the pages are tried too.
            $path === 'listings' => Http::response(['data' => array_slice(array_values($this->homes), $at = (int) ($query['cursor'] ?? 0), 2), 'next_cursor' => $at + 2 < count($this->homes) ? (string) ($at + 2) : null]),
            $path === 'changes' => Http::response(['data' => array_map(fn (string $id): array => ['id' => $id, 'resource' => 'listing', 'type' => 'listing.updated'], array_slice($this->changes, (int) $query['since'])), 'next_cursor' => (string) count($this->changes), 'more' => false]),
            default => isset($this->homes[$id = Str::after($path, 'listings/')]) ? Http::response(['data' => $this->homes[$id]], $this->homes[$id]['status'] === 'withdrawn' ? 410 : 200) : Http::response(['data' => []], $request->method() === 'POST' ? 200 : 404),
        };
    }

    /** @param array<string, mixed> $asked */
    private function tokens(array $asked): PromiseInterface
    {
        if ($asked['grant_type'] === 'authorization_code') {
            $fits = $asked['code'] === 'yes' && rtrim(strtr(base64_encode(hash('sha256', $asked['code_verifier'], true)), '+/', '-_'), '=') === $this->challenge;
        } else {
            $fits = ($this->refresh[$asked['refresh_token']] ?? true) === false;
            $this->refresh[$asked['refresh_token']] = true;
        }

        if (! $fits) {
            return Http::response(['error' => 'invalid_grant'], 400);
        }

        $this->token = 'token-'.++$this->n;
        $this->refresh["refresh-{$this->n}"] = false;

        return Http::response(['access_token' => $this->token, 'refresh_token' => "refresh-{$this->n}", 'expires_in' => 3600, 'connection_id' => 'con_1', 'type' => $this->type, 'agency_name' => 'Bay Realty Geelong', 'agency_abn' => '51824753556']);
    }

    /** @return list<array<string, mixed>> */
    public function to(string $path): array
    {
        return array_values(array_map(fn (array $one): array => $one[1], array_filter($this->calls, fn (array $one): bool => $one[0] === $path)));
    }
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'UTC'));
    Storage::fake('local');
    Storage::fake('media');
    Mail::fake();
    Bus::fake([MakePhoto::class]);
    foreach (['feeds.self-service', 'feeds.soldly', 'feeds.soldly-connect', 'feeds.agents'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'soldly' ? ['address' => 'https://soldsolo.com.au/', 'client_id' => 'sre', 'client_secret' => 'secret', 'webhook_secret' => 'bell'] : null);
    $this->soldly = new FakeSoldly;
    Http::fake($this->soldly->__invoke(...));
    $this->owner = User::factory()->create();
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $join = function (User $user, Role $role): void {
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $this->agency, 'active')->id])->save();
    };
    $join($this->owner, Role::Agency);
    $this->mia = User::factory()->create(['email' => 'mia@example.test', 'name' => 'Mia Chen']);
    $join($this->mia, Role::Agent);
    $this->go = function (?User $user = null, string $code = 'yes') {
        $door = $this->actingAs($user ?? $this->owner)->post('/crm/soldly', [], ['X-Inertia' => 'true'])->assertStatus(409)->headers->get('X-Inertia-Location');
        parse_str((string) parse_url((string) $door, PHP_URL_QUERY), $asked);
        $this->soldly->challenge = $asked['code_challenge'];
        $this->asked = [...$asked, 'door' => Str::before((string) $door, '?')];

        return $this->get('/crm/soldly/back?'.http_build_query(['code' => $code, 'state' => $asked['state']]));
    };
    $this->ring = function (array $news, string $id = 'ev_1', string $secret = 'bell') {
        $body = (string) json_encode($news);

        return $this->call('POST', '/soldly/news', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_SOLDLY_EVENT_ID' => $id, 'HTTP_SOLDLY_SIGNATURE' => 't='.now()->getTimestamp().',v1='.hash_hmac('sha256', now()->getTimestamp().".{$body}", $secret)], content: $body);
    };
    $this->look = function (): SoldlyAccount {
        $this->artisan('feeds:soldly');

        return SoldlyAccount::query()->firstOrFail();
    };
});

it('connects with one yes, and brings every home with its status', function (): void {
    $this->soldly->homes = ['1' => FakeSoldly::home('1'), '2' => FakeSoldly::home('2', ['status' => 'sold', 'price' => ['from' => null, 'display' => 'Sold', 'sold_at' => '2027-01-20']]), '3' => FakeSoldly::home('3', ['address' => ['street_shown' => false], 'price' => ['from' => null, 'display' => 'Contact agent']]), '4' => ['id' => '4', 'status' => 'withdrawn', 'updated_at' => '2027-01-01T00:00:00+00:00'], '5' => FakeSoldly::home('5', ['private_sale' => true])];
    ($this->go)()->assertRedirect('/crm')->assertSessionHasNoErrors();
    expect($this->asked)->toMatchArray(['door' => 'https://soldsolo.com.au/oauth/authorize', 'who' => 'agency', 'response_type' => 'code', 'client_id' => 'sre', 'code_challenge_method' => 'S256', 'scope' => Soldly::SCOPES, 'redirect_uri' => url('/crm/soldly/back')]);

    $home = Listing::query()->where('external_id', '1')->firstOrFail();
    expect(Listing::query()->count())->toBe(3)->and($home->only(['price', 'price_text', 'category', 'land_m2', 'beds', 'agent_id', 'features', 'description']))->toBe(['price' => 640000, 'price_text' => '$640,000 to $680,000', 'category' => 'Duplex', 'land_m2' => 500, 'beds' => 3, 'agent_id' => $this->mia->id, 'features' => ['Pool', 'Solar hot water'], 'description' => "Sun fills the kitchen.\nTwo living rooms & a garden."])
        ->and($home->visits)->toHaveCount(1)->and($home->media)->toHaveCount(1)
        ->and(Listing::query()->where('external_id', '2')->value('status')->value)->toBe('sold')
        // What Soldly hides stays hidden, even though the rest of the data is here.
        ->and(Listing::query()->where('external_id', '3')->first()->only(['show_address', 'show_price', 'price']))->toBe(['show_address' => false, 'show_price' => false, 'price' => null]);
    $this->get('/crm')->assertInertia(fn ($page) => $page->where('connections.0.soldly.state', 'ok')->where('connections.0.soldly.name', 'Bay Realty Geelong')->where('connections.0.problem', null)->missing('connections.0.soldly.token'));
    expect(DB::table('feed_soldly_accounts')->value('refresh'))->not->toContain('refresh-');
});

it('lets nobody finish a connection they did not start', function (): void {
    $this->actingAs($this->owner)->get('/crm/soldly/back?code=yes&state=made-up')->assertSessionHasErrors('soldly');
    ($this->go)(null, 'wrong')->assertSessionHasErrors('soldly');
    $this->get('/crm/soldly/back?code=yes&state='.$this->asked['state'])->assertSessionHasErrors('soldly');
    // The agency asked, and Soldly answered for one agent.
    $this->soldly->type = 'agent';
    ($this->go)()->assertSessionHasErrors('soldly');
    expect(SoldlyAccount::query()->count())->toBe(0);

    ($this->go)($this->mia)->assertSessionHasNoErrors();
    expect($this->asked['who'])->toBe('agent')->and(Connection::query()->sole()->user_id)->toBe($this->mia->id);
    // SRE paused it, so a new yes does not start it again.
    Connection::query()->sole()->pause('sre');
    $this->actingAs($this->mia)->post('/crm/soldly')->assertStatus(422);
});

it('reads only what changed, and at once when Soldly rings', function (): void {
    $this->soldly->homes = ['1' => FakeSoldly::home('1'), '2' => FakeSoldly::home('2')];
    ($this->go)();
    $this->soldly->calls = [];
    $this->soldly->homes['1'] = FakeSoldly::home('1', ['updated_at' => '2027-02-01T10:05:00+00:00', 'price' => ['from' => 600000, 'display' => '$600,000']]);
    $this->soldly->changes = ['1', '1'];

    ($this->ring)(['type' => 'listing.updated', 'data' => ['listing' => ['id' => '1', 'price' => 1]]], secret: 'someone else')->assertStatus(400);
    expect(Listing::query()->where('external_id', '1')->value('price'))->toBe(640000);
    ($this->ring)(['type' => 'listing.updated', 'data' => ['listing' => ['id' => '1', 'price' => 1]]])->assertOk();
    expect(Listing::query()->where('external_id', '1')->value('price'))->toBe(600000)->and($this->soldly->to('listings'))->toBe([])->and($this->soldly->to('listings/1'))->toHaveCount(1);
    ($this->ring)(['type' => 'listing.updated', 'connection_id' => 'con_1'])->assertOk();
    expect($this->soldly->to('changes'))->toHaveCount(1);

    // The bell never rang, so the 15-minute look finds it.
    $this->soldly->homes['2'] = ['id' => '2', 'status' => 'withdrawn', 'updated_at' => '2027-02-01T10:06:00+00:00'];
    $this->soldly->changes[] = '2';
    ($this->look)();
    expect(Listing::query()->where('external_id', '2')->value('status')->value)->toBe('active');
    $this->travel(16)->minutes();
    ($this->look)();
    expect(Listing::query()->where('external_id', '2')->value('status')->value)->toBe('withdrawn');
});

it('gets a new hour by itself, and uses each refresh token once', function (): void {
    ($this->go)();
    $this->travel(2)->hours();
    ($this->look)();
    // Soldly can end the hour early.
    $this->soldly->token = 'other';
    $this->travel(16)->minutes();
    expect(($this->look)()->state)->toBe('ok')->and($this->soldly->n)->toBe(3)->and(array_filter($this->soldly->refresh))->toHaveCount(2);
});

it('says what is wrong, keeps the homes, and offers the next step', function (): void {
    $this->soldly->homes = ['1' => FakeSoldly::home('1')];
    ($this->go)();
    $this->travel(16)->minutes();
    $this->soldly->trouble = [429, [], ['Retry-After' => '90']];
    $account = ($this->look)();
    expect($account->state)->toBe('ok')->and((int) now()->diffInSeconds($account->next_at))->toBe(90);

    $this->soldly->trouble = [503, [], []];
    foreach ([1, 2, 4, 8, 15] as $minutes) {
        $this->travelTo($account->next_at->addSecond());
        $account = ($this->look)();
        expect($account->state)->toBe('trouble')->and((int) round(now()->diffInMinutes($account->next_at)))->toBe($minutes);
    }
    expect(Connection::query()->sole()->collect_fails)->toBe(1);
    Mail::assertNothingQueued();

    foreach (range(1, 2) as $ignored) {
        $this->travelTo($account->next_at->addSecond());
        $account = ($this->look)();
    }
    expect(Connection::query()->sole()->only(['collect_problem', 'collect_fails']))->toBe(['collect_problem' => "We can't reach Soldly. We keep trying.", 'collect_fails' => 3]);
    Mail::assertQueued(LetterMail::class, 1);

    $this->soldly->trouble = null;
    $this->actingAs($this->owner)->post('/crm/'.$account->connection_id.'/check')->assertSessionHasNoErrors();
    expect($account->refresh()->state)->toBe('ok')->and(Connection::query()->sole()->collect_problem)->toBeNull();

    $this->soldly->trouble = [403, ['code' => 'agency_paused'], []];
    $this->travel(16)->minutes();
    expect(($this->look)()->state)->toBe('paused')->and(Listing::query()->value('status')->value)->toBe('active');

    $this->soldly->trouble = [401, ['code' => 'connection_revoked'], []];
    $this->travel(16)->minutes();
    expect(($this->look)()->state)->toBe('ended');
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->letter->subject === 'Please connect Soldly again');
    $before = count($this->soldly->calls);
    $this->travel(1)->hours();
    ($this->look)();
    expect($this->soldly->calls)->toHaveCount($before);

    // A new yes takes the place of the old one, and nothing comes twice.
    $this->soldly->trouble = null;
    ($this->go)()->assertSessionHasNoErrors();
    expect(Connection::query()->count())->toBe(1)->and(Listing::query()->count())->toBe(1)->and($account->refresh()->state)->toBe('ok');
});

it('tells Soldly once how each home stands here', function (): void {
    $this->soldly->homes = ['1' => FakeSoldly::home('1'), '2' => FakeSoldly::home('2')];
    ($this->go)();
    $home = Listing::query()->where('external_id', '1')->firstOrFail();
    expect($this->soldly->to('listings/1/portal-status'))->toBe([['status' => 'live', 'ad_url' => url("/property/{$home->id}")]]);
    $this->soldly->calls = [];
    app(Listings::class)->move($home, Status::Withdrawn, $this->owner);
    expect($this->soldly->to('listings/1/portal-status'))->toBe([['status' => 'removed']])->and($this->soldly->to('listings/2/portal-status'))->toBe([]);
});

it('sends a question about a home into Soldly', function (): void {
    app(Features::class)->change('leads.on', Audience::Everyone, 'test');
    $this->soldly->homes = ['1' => FakeSoldly::home('1')];
    ($this->go)();
    $id = Listing::query()->value('id');
    $this->postJson("/ask/home/{$id}", ['name' => 'Ben Buyer', 'email' => 'ben@example.test', 'message' => 'Is it quiet?', 'agree' => true, 'agreement' => $this->getJson("/ask/home/{$id}")->json('agreement')])->assertOk();
    expect($this->soldly->to('enquiries'))->toBe([['listing_id' => '1', 'source' => 'socialrealestate.ai', 'name' => 'Ben Buyer', 'email' => 'ben@example.test', 'message' => 'Is it quiet?']]);
});

it('takes over from the private address without showing a home twice', function (): void {
    $old = Connection::query()->create(['agency_id' => $this->agency->id, 'crm' => 'soldly', 'code' => 'SREOLD', 'collect_from' => 'https://soldsolo.com.au/x.xml', 'first_received_at' => now()]);
    $home = Listing::query()->create(['agency_id' => $this->agency->id, 'external_id' => 'imported-77', 'source' => $old->source(), 'kind' => 'residential', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'package' => 'Extended Sale']);
    $this->soldly->homes = ['1' => FakeSoldly::home('1')];
    ($this->go)();
    expect(Listing::query()->count())->toBe(1)->and($home->refresh()->only(['external_id', 'package']))->toBe(['external_id' => '1', 'package' => 'Extended Sale'])->and($old->refresh()->is_on)->toBeFalse();
    $this->get('/crm')->assertInertia(fn ($page) => $page->has('connections', 1));
});

it('syncs everything at most every five minutes, and forgets the keys when it is disconnected', function (): void {
    ($this->go)();
    $id = Connection::query()->value('id');
    $this->soldly->calls = [];
    $this->post("/crm/{$id}/sync")->assertSessionHas('message', 'We read everything a moment ago. You can do it again in 5 minutes.');
    expect($this->soldly->to('listings'))->toBe([]);
    $this->travel(6)->minutes();
    $this->post("/crm/{$id}/sync");
    expect($this->soldly->to('listings'))->toHaveCount(1)->and($this->soldly->to('listings')[0])->toMatchArray(['status' => 'all']);
    $this->actingAs($this->mia)->delete("/crm/{$id}/soldly")->assertForbidden();
    $this->actingAs($this->owner)->delete("/crm/{$id}/soldly")->assertSessionHasNoErrors();
    expect($this->soldly->to('oauth/revoke'))->toHaveCount(1)->and(SoldlyAccount::query()->sole()->only(['state', 'token', 'refresh']))->toBe(['state' => 'ended', 'token' => '', 'refresh' => ''])->and(Connection::query()->sole()->is_on)->toBeFalse();
});
