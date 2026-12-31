<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Device;
use App\Modules\Assistant\Call;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Payer;
use App\Modules\Groups\Ask;
use App\Modules\Groups\Group;
use App\Modules\Ideas\Idea;
use App\Modules\Ideas\Thanks;
use App\Modules\Inspections\Booking;
use App\Modules\Inspections\Door;
use App\Modules\Inspections\Visits;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Visit;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Messages\LetterMail;
use App\Modules\Messages\SendPush;
use App\Modules\Moments\Moment;
use App\Modules\Offers\Round;
use App\Modules\Payouts\Papers;
use App\Modules\Payouts\Withdrawal;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Modules\Sellers\Card;
use App\Modules\Sellers\Desk;
use App\Modules\Sellers\Report;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Mail::fake();
    config(['mail.server_mailer' => 'smtp']);
    $this->travelTo('2027-03-02 01:00:00');

    foreach (['access.app', 'messages.push', 'search.site', 'search.plain-words', 'search.alerts', 'site.public', 'leads.on', 'inbox.on', 'inspections.on', 'assistant.ask', 'rewards.on', 'wallet.on', 'module.moments', 'sharing.today', 'sharing.reels', 'assistant.calls', 'module.ideas', 'ideas.wall'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    DB::table('place_suburbs')->insert(['slug' => 'lara-vic-3212', 'name' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'lat' => -38.02, 'lng' => 144.41, 'homes' => 900]);
    $owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $owner->id]);
    $role = fn (User $user, Role $role): Membership => tap(app(People::class)->add($user, $role, $this->agency, 'active'), fn (Membership $one) => $user->forceFill(['last_role' => (string) $one->id])->save());
    $role($owner, Role::Agency);
    $this->owner = $owner;
    $this->agent = User::factory()->create(['name' => 'Mia Chen', 'password' => 'a long enough password']);
    $role($this->agent, Role::Agent);
    $this->buyer = User::factory()->create(['name' => 'Daniel Price', 'email' => 'daniel@example.com', 'password' => null]);
    app(People::class)->join($this->buyer, Role::Buyer);
    $this->home = app(Listings::class)->save(new Listing(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 700000, 'beds' => 3, 'headline' => 'A home', 'description' => 'Near the park.', 'published_at' => now()], null);
    $this->time = app(OpenTimes::class)->put($this->home->id, null, now()->toImmutable()->addMinutes(30), now()->toImmutable()->addMinutes(60));

    // One phone. It keeps no cookies: only the attempt while signing in, and the token after it.
    $this->phone = function (string $email, ?string $password = null): string {
        $start = $this->postJson('/api/v1/sign-in', ['email' => $email])->assertOk();
        $attempt = (string) $start->headers->get('X-Attempt');

        if ($password !== null) {
            $this->withHeader('X-Attempt', $attempt)->postJson('/api/v1/sign-in/way', ['way' => 'password'])->assertOk();
        }
        $code = null;
        Mail::assertQueued(LetterMail::class, function (LetterMail $mail) use (&$code): bool {
            $code = $mail->letter->code ?? $code;

            return true;
        });
        $token = $this->withHeader('X-Attempt', $attempt)->postJson('/api/v1/sign-in/answer', ['answer' => $password ?? $code, 'device' => "Daniel's iPhone 15"])->json('token');
        $this->flushHeaders();

        return (string) $token;
    };
    $this->as = function (string $token) {
        app('auth')->forgetGuards();
        app('request')->attributes->replace([]);

        return $this->withToken($token);
    };
});

it('signs a phone in with a code, and ends it from the Security page', function (): void {
    $token = ($this->phone)('daniel@example.com');
    expect(strlen($token))->toBe(64)->and(Device::query()->where('user_id', $this->buyer->id)->sole()->name)->toBe("SRE app on Daniel's iPhone 15")->and(json_encode(DB::table('signed_in_devices')->get()))->not->toContain($token);
    ($this->as)($token)->getJson('/api/v1/me')->assertOk()->assertJson(['name' => 'Daniel Price', 'role' => ['key' => 'buyer'], 'mustProtect' => false]);
    Device::query()->update(['ended_at' => now()]);
    ($this->as)($token)->getJson('/api/v1/me')->assertUnauthorized()->assertJson(['code' => 'signed-out']);
    ($this->as)('nonsense')->getJson('/api/v1/homes')->assertUnauthorized();
    $this->flushHeaders()->getJson('/api/v1/me')->assertUnauthorized();
});

it('does not say if an account exists, stops guesses, and keeps attempts apart', function (): void {
    $known = $this->postJson('/api/v1/sign-in', ['email' => 'daniel@example.com'])->json();
    $unknown = $this->postJson('/api/v1/sign-in', ['email' => 'nobody@example.com']);
    expect(array_keys($unknown->json('now')))->toBe(array_keys($known['now']));
    $this->postJson('/api/v1/sign-in/answer', ['answer' => '123456', 'device' => 'Phone'])->assertUnprocessable();

    foreach (range(1, 7) as $try) {
        $last = $this->withHeader('X-Attempt', (string) $unknown->headers->get('X-Attempt'))->postJson('/api/v1/sign-in/answer', ['answer' => '000000', 'device' => 'Phone'])->assertUnprocessable();
    }
    expect($last->json('errors.answer.0'))->toContain('Too many tries');
});

it('sends an agent without a strong sign-in to the website first', function (): void {
    $this->agent->forceFill(['password' => null])->save();
    $token = ($this->phone)($this->agent->email);
    ($this->as)($token)->getJson('/api/v1/me')->assertOk()->assertJson(['mustProtect' => true]);
    ($this->as)($token)->getJson('/api/v1/leads')->assertForbidden()->assertJson(['code' => 'protect']);
});

it('lets a buyer search, save, ask, book and check in with only the app', function (): void {
    $token = ($this->phone)('daniel@example.com');
    $me = fn () => ($this->as)($token);
    $id = $this->home->id;
    $filters = $me()->postJson('/api/v1/homes/words', ['words' => '3 bed house in Lara under 800k'])->assertOk()->json('filters');
    $me()->getJson('/api/v1/homes?'.http_build_query($filters))->assertOk()->assertJsonPath('homes.0.id', $id)->assertJsonPath('total', 1);
    $me()->postJson("/api/v1/homes/{$id}/save", ['on' => true])->assertJson(['saved' => true]);
    // The website shows it at once: there is one list.
    $this->flushHeaders()->actingAs($this->buyer)->get('/saved')->assertInertia(fn ($page) => $page->where('folders.0.homes.0.listing', $id));
    $me()->postJson('/api/v1/saved/searches', ['name' => 'Lara', 'often' => 'daily', 'filters' => $filters])->assertOk()->assertJson(['ok' => true]);
    $me()->getJson('/api/v1/saved')->assertJsonPath('searches.0.filters.beds', '3')->assertJsonPath('folders.0.homes.0.card.id', $id);
    $form = $me()->getJson("/api/v1/ask/home/{$id}")->json();
    $talk = $me()->postJson("/api/v1/ask/home/{$id}", ['name' => 'Daniel', 'email' => 'daniel@example.com', 'message' => 'Is the shed included?', 'wants' => ['question'], 'agree' => true, 'agreement' => $form['agreement']])->json('talk');
    $me()->getJson("/api/v1/talks/{$talk}")->assertJsonPath('talk.messages.0.isOurs', true)->assertJsonPath('talk.home', $id);
    $me()->postJson("/api/v1/talks/{$talk}", ['words' => 'And the oven?', 'key' => 'phone-00001'])->assertOk()->assertJsonPath('messages.0.words', 'And the oven?');
    $book = $me()->getJson("/api/v1/homes/{$id}/book")->assertOk()->json();
    $me()->postJson("/api/v1/homes/{$id}/book", ['visit' => $book['times'][0]['id'], 'name' => 'Daniel', 'email' => 'daniel@example.com', 'agree' => true, 'agreement' => $book['agreement']])->assertJson(['ok' => true, 'mine' => true]);
    $visit = $me()->getJson('/api/v1/visits')->assertJsonPath('days.0.stops.0.home', $id)->json('days.0.stops.0.token');
    $me()->getJson("/api/v1/visits/{$visit}")->assertJsonPath('visit.status', 'booked');
    $code = app(Door::class)->code($this->time);
    $door = $me()->getJson("/api/v1/in/{$code}")->assertJson(['open' => true])->json();
    $me()->postJson("/api/v1/in/{$code}", ['name' => 'Daniel', 'email' => 'daniel@example.com', 'agree' => true, 'agreement' => $door['agreement'], 'key' => (string) Str::uuid()])->assertJson(['ok' => true]);
    expect(Booking::query()->sole()->came_at)->not->toBeNull();
});

it('lets an agent see, call and move a lead, and nobody else', function (): void {
    $form = $this->getJson("/api/v1/ask/home/{$this->home->id}")->json();
    $this->postJson("/api/v1/ask/home/{$this->home->id}", ['name' => 'Jo', 'phone' => '0412345678', 'wants' => ['visit'], 'agree' => true, 'agreement' => $form['agreement']])->assertOk();
    $token = ($this->phone)($this->agent->email, 'a long enough password');
    expect($token)->toBe('');
    // An agent needs two proofs. The code is the second.
    $start = $this->postJson('/api/v1/sign-in', ['email' => $this->agent->email]);
    $attempt = ['X-Attempt' => (string) $start->headers->get('X-Attempt')];
    $this->postJson('/api/v1/sign-in/way', ['way' => 'password'], $attempt);
    expect($this->postJson('/api/v1/sign-in/answer', ['answer' => 'a long enough password', 'device' => 'Pixel 8'], $attempt)->json('now.step'))->toBe('email');
    $code = null;
    Mail::assertQueued(LetterMail::class, function (LetterMail $mail) use (&$code): bool {
        $code = $mail->letter->code ?? $code;

        return true;
    });
    $token = (string) $this->postJson('/api/v1/sign-in/answer', ['answer' => $code, 'device' => 'Pixel 8'], $attempt)->json('token');
    $me = fn () => ($this->as)($token);
    $list = $me()->getJson('/api/v1/leads')->assertOk()->assertJsonPath('leads.0.name', 'Jo')->json();
    $lead = $list['leads'][0]['id'];
    $me()->postJson("/api/v1/leads/{$lead}/called", ['how' => 'spoke', 'words' => 'Comes on Saturday'])->assertJson(['ok' => true]);
    $me()->putJson("/api/v1/leads/{$lead}/stage", ['stage' => $list['stages'][1]['id']])->assertJson(['ok' => true]);
    $me()->getJson("/api/v1/leads/{$lead}")->assertJsonPath('lead.stage', $list['stages'][1]['id'])->assertJsonPath('lead.waiting', false);
    $me()->getJson('/api/v1/today')->assertOk()->assertJsonStructure(['kpis', 'tasks']);
    $buyer = ($this->phone)('daniel@example.com');
    ($this->as)($buyer)->getJson("/api/v1/leads/{$lead}")->assertNotFound();
});

it('rings the phone, says who, never what, and waits for the morning', function (): void {
    $token = ($this->phone)('daniel@example.com');
    ($this->as)($token)->putJson('/api/v1/push', ['token' => 'ExponentPushToken[abcDEF123]'])->assertOk();
    Queue::fake([SendPush::class]);
    $tell = fn (string $key) => app(Notifier::class)->tell($this->buyer, new Alert(AlertKind::Chat, $key, 'Mia Chen wrote to you', 'The owner wants 690 thousand', '/messages/1', wait: 10));
    $tell('chat.1.1');
    Queue::assertPushed(SendPush::class, 1);
    $this->travelTo('2027-03-02 12:00:00');
    $tell('chat.2.1');
    Queue::assertPushed(SendPush::class, 1);
    $this->travelTo('2027-03-02 20:05:00');
    $this->artisan('alerts:release');
    Queue::assertPushed(SendPush::class, 2);
    ($this->as)($token)->putJson('/api/v1/push/choices', ['push' => ['chat' => false]])->assertOk();
    $tell('chat.3.1');
    Queue::assertPushed(SendPush::class, 2);

    Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
    app()->call([new SendPush($this->buyer->id, 'Mia Chen wrote to you', '/messages/1', 'chat'), 'handle']);
    Http::assertSent(fn ($request): bool => $request[0]['title'] === 'Mia Chen wrote to you' && ! str_contains($request->body(), '690'));
    expect(DB::table('push_lines')->count())->toBe(0);
});

it('stops ringing a phone that was signed out', function (): void {
    $token = ($this->phone)('daniel@example.com');
    ($this->as)($token)->putJson('/api/v1/push', ['token' => 'ExponentPushToken[abcDEF123]']);
    ($this->as)($token)->postJson('/api/v1/sign-out')->assertOk();
    Http::fake();
    app()->call([new SendPush($this->buyer->id, 'Hello', '/', null), 'handle']);
    Http::assertNothingSent();
});

it('closes an account at once, brings it back in 14 days, and then removes the person', function (): void {
    $token = ($this->phone)('daniel@example.com');
    ($this->as)($token)->postJson("/api/v1/homes/{$this->home->id}/save", ['on' => true]);
    app(Visits::class)->book(app(OpenTimes::class)->find(app(OpenTimes::class)->put($this->home->id, null, now()->toImmutable()->addDays(30), now()->toImmutable()->addDays(30)->addHour())), ['name' => 'Daniel', 'email' => 'daniel@example.com', 'phone' => null, 'people' => 1], $this->buyer);
    ($this->as)($token)->postJson('/api/v1/account/close', [])->assertUnprocessable();
    ($this->as)($token)->postJson('/api/v1/account/close', ['sure' => true])->assertOk()->assertJson(['ok' => true]);
    ($this->as)($token)->getJson('/api/v1/me')->assertUnauthorized();
    $this->flushHeaders();
    ($this->phone)('daniel@example.com');
    expect($this->buyer->refresh()->closes_at)->toBeNull();

    $this->buyer->forceFill(['closes_at' => now()->subMinute()])->save();
    $this->artisan('accounts:erase');
    $gone = $this->buyer->refresh();
    expect($gone->name)->toBe('Someone who left')->and($gone->email)->not->toContain('daniel')->and($gone->phone)->toBeNull()->and(Device::query()->where('user_id', $gone->id)->count())->toBe(0)
        ->and(DB::table('saved_folders')->where('user_id', $gone->id)->count())->toBe(0)->and(Booking::query()->sole()->status)->toBe('cancelled')->and(json_encode(Booking::query()->get()))->not->toContain('daniel');
});

it('does not let someone leave others without help', function (): void {
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->post('/account/close', ['sure' => true])->assertSessionHasErrors('sure');
    expect(session('errors')->first('sure'))->toContain('You run Bay Realty');
    $payer = Payer::query()->create(['user_id' => $this->buyer->id, 'name' => 'Daniel', 'email' => 'daniel@example.com']);
    DB::table('bills')->insert(['payer_id' => $payer->id, 'user_id' => $this->buyer->id, 'status' => Bill::OWED[0], 'kind' => 'listing', 'gst' => 0, 'total' => 5000, 'created_at' => now(), 'updated_at' => now()]);
    app('auth')->forgetGuards();
    $this->actingAs($this->buyer)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->post('/account/close', ['sure' => true])->assertSessionHasErrors('sure');
    expect(session('errors')->first('sure'))->toContain('bill to pay');
    app('auth')->logout();
    $this->get('/close-account')->assertOk();
});

it('tells an old app to update, and closes the door when it is off', function (): void {
    app(Settings::class)->set('access.app-oldest', '2.0.0', 'test');
    $this->getJson('/api/v1/start')->assertJson(['open' => true, 'oldest' => '2.0.0']);
    app(Features::class)->change('access.app', Audience::Off, 'test');
    $this->getJson('/api/v1/start')->assertOk()->assertJson(['open' => false]);
    $this->postJson('/api/v1/sign-in', ['email' => 'daniel@example.com'])->assertNotFound();
    $this->getJson('/api/v1/homes')->assertNotFound();
});

/* An app on a phone may be a year old. Fields may be added to version 1, and never taken away. */
it('never loses a field that an app in the shops may use', function (): void {
    // The fields of a time are there when SRE shows times to everyone.
    app(Settings::class)->set('inspections.sign-in', false, 'test');
    $form = $this->getJson("/api/v1/ask/home/{$this->home->id}")->json();
    $token = ($this->phone)('daniel@example.com');
    $me = fn () => ($this->as)($token);
    $talk = $me()->postJson("/api/v1/ask/home/{$this->home->id}", ['name' => 'Daniel', 'email' => 'daniel@example.com', 'message' => 'Hi there', 'wants' => ['question'], 'agree' => true, 'agreement' => $form['agreement']])->json('talk');
    $me()->postJson("/api/v1/homes/{$this->home->id}/save", ['on' => true]);
    $book = $me()->getJson("/api/v1/homes/{$this->home->id}/book")->json();
    $me()->postJson("/api/v1/homes/{$this->home->id}/book", ['visit' => $book['times'][0]['id'], 'name' => 'Daniel', 'email' => 'daniel@example.com', 'agree' => true, 'agreement' => $book['agreement']]);
    app(Notifier::class)->tell($this->buyer, new Alert(AlertKind::Chat, 'chat.9.1', 'Hello', null, '/messages/1'));
    $visit = $me()->getJson('/api/v1/visits')->json('days.0.stops.0.token');
    app(Ledger::class)->stand('correction:shape', [new Balance(Account::Ready, 50000, $this->buyer->id, 'Thank you'), new Balance(Account::Sre, -50000)], 'correction', 'Thank you');
    app(Features::class)->change('module.payouts', Audience::Everyone, 'test');
    $me()->postJson('/api/v1/payout/details', ['kind' => 'person', 'tax' => 'hobby', 'name' => 'Daniel Price', 'street' => '1 Bay Road', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'holder' => 'D Price', 'bsb' => '063000', 'number' => '12345678', 'signed' => 'Daniel Price', 'agree' => true])->assertOk();
    $me()->postJson('/api/v1/payout', ['amount' => 5000])->assertOk()->assertJson(['ok' => true]);
    $paid = Withdrawal::query()->sole();
    DB::transaction(fn () => app(Papers::class)->issue($paid, 'note'));
    foreach (['module.groups', 'module.sharing', 'sharing.earn', 'rewards.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $account = User::factory()->create(['is_group' => true]);
    $group = Group::query()->create(['account_id' => $account->id, 'legal_name' => 'Club', 'name' => 'Club', 'abn' => '51824753556', 'status' => 'live', 'page' => ['cause' => 'Boats', 'aim' => null, 'goal' => null, 'suburb' => null, 'picture' => null]]);
    $group->people()->create(['user_id' => $this->buyer->id, 'role' => 'manager', 'status' => 'active', 'is_first' => true, 'since' => now()]);
    $group->people()->create(['user_id' => $this->owner->id, 'role' => 'supporter', 'status' => 'active', 'since' => now()]);
    Ask::query()->create(['group_id' => $group->id, 'kind' => 'pay', 'words' => 'Move $20', 'data' => [], 'status' => 'waiting', 'asked_by' => $this->buyer->id]);
    app(Ledger::class)->stand('correction:club', [new Balance(Account::Ready, 5000, $account->id, 'Shared'), new Balance(Account::Sre, -5000)], 'correction', 'Shared');
    app(Features::class)->change('module.sellers', Audience::Everyone, 'test');
    $card = Card::query()->create(['user_id' => $this->buyer->id, 'category' => 'House', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212']);
    app(Desk::class)->link($this->home->id, $this->buyer->id);
    Report::query()->create(['listing_id' => $this->home->id, 'week' => '2027-01-04', 'numbers' => ['people' => 1], 'advice' => ['Share it'], 'note' => null]);
    foreach ([['agent_id' => $this->buyer->id], ['link_user_id' => $this->buyer->id]] as $at => $who) {
        Call::query()->create([...$who, 'token' => str_repeat((string) $at, 40), 'kind' => 'agent', 'caller' => 'Sam', 'about' => 'A question', 'name' => 'Jo', 'phone' => '0400 000 000', 'agreed' => 'Yes', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'zone' => 'Australia/Melbourne']);
    }
    DB::table('ai_answers')->insert(['who' => 'visitors', 'question' => 'Rates?', 'answer' => 'No', 'state' => 'unknown', 'source' => 'agent', 'agent_id' => $this->buyer->id, 'is_gap' => true, 'created_at' => now()]);
    $idea = Idea::query()->create(['user_id' => $this->buyer->id, 'role' => 'buyer', 'kind' => 'idea', 'title' => 'A map', 'words' => 'Please', 'stepped_at' => now()]);
    Thanks::query()->create(['idea_id' => $idea->id, 'user_id' => $this->buyer->id, 'token' => 'abcdefghij', 'credits' => 10, 'message' => 'Thank you', 'live_on' => '2027-03-01', 'wall' => 'ask']);
    $fields = function (mixed $value, string $at = '') use (&$fields): array {
        if (! is_array($value)) {
            return [$at];
        }

        return $value === [] ? [$at] : array_values(array_unique(array_merge(...array_map(fn (string|int $key, mixed $one): array => is_int($key) ? $fields($one, "{$at}[]") : [...$fields($one, ltrim("{$at}.{$key}", '.'))], array_keys($value), $value))));
    };
    $found = [];

    foreach (['start' => '/start', 'me' => '/me', 'homes' => '/homes?market=buy', 'home' => "/homes/{$this->home->id}", 'saved' => '/saved', 'talks' => "/talks/{$talk}", 'visits' => '/visits', 'visit' => "/visits/{$visit}", 'book' => "/homes/{$this->home->id}/book", 'alerts' => '/alerts', 'rewards' => '/rewards', 'wallet' => '/wallet', 'payout' => '/payout', 'sum' => '/payout/sum?cents=5000', 'details' => '/payout/details', 'earn' => '/share', 'group' => '/group', 'statement' => '/wallet/2027-03', 'mine' => '/my-assistant', 'ideas' => '/ideas', 'thanked' => '/ideas/thanks', 'booked' => '/call/'.str_repeat('0', 40), 'caller' => "/assistant/who?home={$this->home->id}", 'callForm' => "/assistant/calls/home/{$this->home->id}"] as $name => $path) {
        $found[$name] = $fields($me()->getJson("/api/v1{$path}")->assertOk()->json());
        sort($found[$name]);
    }
    $found['answer'] = $fields($me()->postJson('/api/v1/assistant/ask', ['question' => 'Can someone call me?', 'home' => $this->home->id])->assertOk()->json());
    sort($found['answer']);
    $found['kit'] = $fields($me()->postJson("/api/v1/share/{$this->home->id}", [])->assertOk()->json());
    sort($found['kit']);
    $found['shares'] = $fields($me()->postJson('/api/v1/shares', ['path' => '/', 'title' => 'Home'])->assertOk()->json());
    sort($found['shares']);
    Visit::query()->create(['listing_id' => $this->home->id, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour()]);
    app(People::class)->add($this->buyer, Role::Seller, null, 'active');
    app(CurrentRole::class)->refresh();
    $seller = Membership::query()->where(['user_id' => $this->buyer->id, 'role' => 'seller'])->value('id');
    $me()->postJson('/api/v1/role', ['id' => (string) $seller]);

    app(Features::class)->change('module.offers', Audience::Everyone, 'test');
    app(Settings::class)->set('offers.advice', 'Sample Lawyers', 'test');
    $terms = ['late_minutes' => 10, 'shows' => 'best', 'ends_at' => now()->addWeek(), 'first_end' => now()->addWeek(), 'terms' => ['deposit' => 10, 'days' => 60, 'conditions' => ['finance'], 'note' => 'Hello']];
    $offerFor = function (Listing $home) use ($terms): Round {
        $round = Round::query()->create(['listing_id' => $home->id, 'opened_by' => $this->owner->id, ...$terms]);
        $offer = $round->offers()->create(['user_id' => $this->buyer->id, 'number' => 1, 'person' => ['name' => 'Sam', 'email' => 'sam@example.test', 'phone' => null], 'agreed' => 'Yes']);
        $offer->versions()->create(['price' => 60000000, 'deposit' => 10, 'settle_days' => 60, 'conditions' => ['finance'], 'words' => 'Hello', 'at' => now()]);

        return $round;
    };
    $other = $this->home->replicate();
    $other->fill(['street_number' => '77'])->save();
    $mine = $offerFor($this->home);
    $theirs = $offerFor($other);

    Moment::query()->create(['user_id' => $this->buyer->id, 'kind' => 'listed', 'part' => 'seller', 'key' => 'listed.1', 'listing_id' => $this->home->id, 'data' => []]);

    foreach (['moments' => '/moments', 'roles' => '/roles', 'offers' => '/offers', 'offer-host' => "/offers/{$mine->id}", 'offer-buyer' => "/offers/{$theirs->id}", 'sell' => '/sell', 'follow' => "/sell/homes/{$this->home->id}"] as $name => $path) {
        $found[$name] = $fields($me()->getJson("/api/v1{$path}")->assertOk()->json());
        sort($found[$name]);
    }

    // Early Access: what a member sees, with one home.
    app(Features::class)->change('early.on', Audience::Everyone, 'test');
    DB::table('early_passes')->insert(['user_id' => $this->buyer->id, 'ends_at' => now()->addMonth(), 'wants' => '{"places":[],"most":null,"beds":null}', 'created_at' => now(), 'updated_at' => now()]);
    $other->update(['status' => 'early_access']);
    DB::table('home_phases')->insert(['listing_id' => $other->id, 'started_at' => now(), 'early_until' => now()->addDays(7), 'soon_until' => now()->addDays(9)]);
    $page = $me()->getJson('/api/v1/early')->assertOk()->json();
    expect($page['homes'])->toHaveCount(1)->and(json_encode($page))->not->toContain('packs');
    $found['early'] = $fields($page);
    sort($found['early']);

    $file = base_path('../shared/api/v1.json');

    if (getenv('WRITE_SHAPES') === '1') {
        file_put_contents($file, json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    foreach (json_decode((string) file_get_contents($file), true) as $name => $wanted) {
        expect(array_values(array_diff($wanted, $found[$name])))->toBe([], "Version 1 lost a field in {$name}");
    }
});

it('tells Apple and Google which links the app opens, once the numbers are known', function (): void {
    $this->get('/.well-known/apple-app-site-association')->assertNotFound();
    $this->get('/.well-known/assetlinks.json')->assertNotFound();
    $key = implode(':', array_fill(0, 32, 'AB'));
    app(Settings::class)->set('access.app-apple', 'ABCDE12345', 'test');
    app(Settings::class)->set('access.app-android', $key, 'test');
    $this->get('/.well-known/apple-app-site-association')->assertOk()->assertHeader('Content-Type', 'application/json')->assertJsonPath('applinks.details.0.appIDs.0', 'ABCDE12345.ai.socialrealestate.app');
    $this->get('/.well-known/assetlinks.json')->assertOk()->assertJsonPath('0.target.sha256_cert_fingerprints.0', $key);
});
