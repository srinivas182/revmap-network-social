<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Integration;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Social\Account;
use App\Modules\Social\LinkedIn;
use App\Modules\Social\SocialPost;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\Client\Request as Asked;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Sleep::fake();
    Http::preventStrayRequests();

    foreach (['module.social', 'module.sharing', 'sharing.earn', 'site.public'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    Integration::query()->create(['service' => 'meta-posts', 'credentials' => ['app_id' => '123456789', 'app_secret' => 'secret'], 'is_on' => true]);
    Integration::query()->create(['service' => 'linkedin-posts', 'credentials' => ['client_id' => 'abc', 'client_secret' => 'secret'], 'is_on' => true]);
    $owner = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $owner->id]);
    $this->mia = User::factory()->create(['name' => 'Mia Chen']);
    $this->mia->forceFill(['last_role' => (string) app(People::class)->add($this->mia, Role::Agent, $agency, 'active')->id])->save();
    $this->home = Listing::query()->create(['agency_id' => $agency->id, 'agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'published_at' => now()->subDay()]);
    $this->artisan('search:rebuild');
    $this->account = fn (string $place, array $with = []): Account => Account::query()->create(['user_id' => $this->mia->id, 'place' => $place, 'external_id' => '77', 'name' => "My {$place}", 'token' => "token-{$place}", ...$with]);
    $this->now = fn (array $accounts, array $with = []) => $this->actingAs($this->mia)->postJson("/share/{$this->home->id}/now", ['accounts' => array_map(fn (Account $one): int => $one->id, $accounts), 'key' => 'k1', ...$with]);
});

it('connects a Page and its Instagram, and keeps the keys encrypted', function (): void {
    Http::fake([
        '*oauth/access_token*' => Http::sequence()->push(['access_token' => 'short'])->push(['access_token' => 'long']),
        '*me/accounts*' => Http::response(['data' => [['id' => '10', 'name' => 'Mia Sells', 'access_token' => 'page-key', 'tasks' => ['CREATE_CONTENT'], 'instagram_business_account' => ['id' => '20', 'username' => 'mia.sells']], ['id' => '11', 'name' => 'Only reads', 'access_token' => 'x', 'tasks' => ['ANALYZE']]]]),
    ]);
    $to = (string) $this->actingAs($this->mia)->get('/social/connect/meta')->headers->get('Location');
    parse_str((string) parse_url($to, PHP_URL_QUERY), $query);
    expect($to)->toStartWith('https://www.facebook.com/')->and($query['scope'])->not->toContain('messag');
    $this->get('/social/back/meta?code=abc&state='.$query['state'])->assertRedirect('/social')->assertSessionHas('message', '2 accounts are connected.');
    expect(Account::query()->orderBy('id')->pluck('name')->all())->toBe(['Mia Sells', '@mia.sells'])->and((string) DB::table('social_accounts')->value('token'))->not->toContain('page-key');
    $this->get('/social')->assertInertia(fn ($page) => $page->component('social/index')->has('accounts', 2)->missing('accounts.0.token'));
});

it('takes no answer to a question that we did not ask', function (): void {
    $this->actingAs($this->mia)->get('/social/back/meta?code=abc&state=xyz')->assertRedirect('/social')->assertSessionHas('message', 'Facebook was not connected. Please try again.');
    $this->get('/social/connect/linkedin');
    $this->get('/social/back/linkedin?code=abc&state=wrong');
    expect(Account::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('posts to a Page, Instagram and LinkedIn with one press', function (): void {
    Http::fake([
        '*/77/feed' => Http::response(['id' => '77_5']), '*/77/media' => Http::response(['id' => '900']), '*/900*' => Http::sequence()->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'FINISHED']), '*/77/media_publish' => Http::response(['id' => '901']), '*/901*' => Http::response(['permalink' => 'https://www.instagram.com/p/abc/']),
        '*share*picture*' => Http::response('jpeg'), '*/rest/images*' => Http::response(['value' => ['uploadUrl' => 'https://www.linkedin.com/up/1', 'image' => 'urn:li:image:1']]), 'https://www.linkedin.com/up/1' => Http::response('', 201), '*/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:55']), '*' => Http::response('jpeg'),
    ]);
    $ids = ($this->now)([($this->account)('facebook'), ($this->account)('instagram'), ($this->account)('linkedin')])->assertOk()->json();
    expect($ids)->toHaveCount(3)->and(SocialPost::query()->orderBy('id')->pluck('address', 'state')->all())->toBe(['done' => 'https://www.linkedin.com/feed/update/urn:li:share:55']);
    expect(SocialPost::query()->orderBy('id')->pluck('address')->all())->toBe(['https://www.facebook.com/77_5', 'https://www.instagram.com/p/abc/', 'https://www.linkedin.com/feed/update/urn:li:share:55']);
    Http::assertSent(fn (Asked $one): bool => str_ends_with($one->url(), '/77/feed') && str_contains((string) $one['link'], '/s/') && ! str_contains((string) $one['message'], '{link}') && $one['appsecret_proof'] === hash_hmac('sha256', 'token-facebook', 'secret'));
    Http::assertSent(fn (Asked $one): bool => str_ends_with($one->url(), '/77/media') && str_contains((string) $one['image_url'], 'signature='));
    Http::assertSent(fn (Asked $one): bool => str_ends_with($one->url(), '/rest/posts') && $one['content']['article']['thumbnail'] === 'urn:li:image:1' && $one->hasHeader('LinkedIn-Version', LinkedIn::VERSION));
    $this->getJson('/social/state?ids[]='.$ids[0])->assertJsonPath('0.state', 'done');
});

it('never posts twice for one press, and keeps the mark on own words', function (): void {
    Http::fake(['*/77/feed' => Http::response(['id' => '77_5'])]);
    $page = ($this->account)('facebook');
    ($this->now)([$page], ['own' => 'Look at this one']);
    ($this->now)([$page], ['own' => 'Look at this one']);
    Http::assertSentCount(1);
    Http::assertSent(fn (Asked $one): bool => str_contains((string) $one['message'], 'Look at this one'));
});

it('says why it did not work, and asks to connect again', function (): void {
    Http::fake(['*/77/feed' => Http::response(['error' => ['code' => 190, 'message' => 'secret words of Meta']], 400)]);
    $page = ($this->account)('facebook');
    ($this->now)([$page])->assertOk();
    expect(SocialPost::query()->sole()->only(['state', 'why']))->toBe(['state' => 'failed', 'why' => 'Facebook closed the connection. Please connect again.'])->and($page->fresh()->isBroken())->toBeTrue();
    ($this->now)([$page], ['key' => 'k2'])->assertJsonValidationErrors(['accounts' => 'Choose an account that is connected.']);
});

it('posts only to accounts of the member, and not more than a day allows', function (): void {
    Http::fake(['*/77/feed' => Http::response(['id' => '77_5'])]);
    $other = Account::query()->create(['user_id' => User::factory()->create()->id, 'place' => 'facebook', 'external_id' => '5', 'name' => 'Not mine', 'token' => 'x']);
    ($this->now)([$other])->assertJsonValidationErrors('accounts');
    $this->deleteJson("/social/{$other->id}")->assertNotFound();
    app(Settings::class)->set('social.day', 1, 'test');
    $page = ($this->account)('facebook');
    ($this->now)([$page])->assertOk();
    ($this->now)([$page], ['key' => 'k2'])->assertJsonValidationErrors(['accounts' => 'You can post 1 times in a day.']);
});

it('is not there while it is off', function (): void {
    app(Features::class)->change('module.social', Audience::Off, 'test');
    $this->actingAs($this->mia)->get('/social')->assertNotFound();
    ($this->now)([($this->account)('facebook')])->assertNotFound();
    $this->postJson("/share/{$this->home->id}")->assertJsonPath('social', null);
});

it('keeps signs that mean something to LinkedIn as plain signs', function (): void {
    expect(LinkedIn::plain('3 beds (big) @home #Geelong [x]'))->toBe('3 beds \\(big\\) \\@home #Geelong \\[x\\]');
});
