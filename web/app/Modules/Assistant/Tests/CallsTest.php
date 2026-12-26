<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Call;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Assistant\Numbers;
use App\Modules\Assistant\Wish;
use App\Modules\Leads\Lead;
use App\Modules\Leads\Stage;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    foreach (['assistant.ask', 'assistant.anything', 'assistant.calls', 'module.sharing', 'site.public', 'support.on', 'leads.on', 'search.site', 'inspections.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    // Monday, 8 am in Melbourne.
    $this->travelTo('2027-05-02 22:00:00');
    $this->written = null;
    $this->facts = [];
    $this->rules = [];
    $this->mock(Writer::class, function ($writer): void {
        $writer->shouldReceive('isReady')->andReturnUsing(fn (): bool => $this->written !== null);
        $writer->shouldReceive('write')->andReturnUsing(function (string $rules, string $facts): ?array {
            $this->facts[] = $facts;
            $this->rules[] = $rules;

            return ['text' => $this->written, 'in' => 1000, 'out' => 100];
        });
    });
    $agentOf = function (string $name): array {
        $owner = User::factory()->create();
        $agency = Agency::query()->create(['name' => "{$name} Realty", 'owner_id' => $owner->id]);
        app(People::class)->add($owner, Role::Agency, $agency, 'active');
        $agent = User::factory()->create(['name' => $name]);
        $member = app(People::class)->add($agent, Role::Agent, $agency, 'active');
        $agent->forceFill(['last_role' => (string) $member->id])->save();

        return [$agent, $agency];
    };
    [$this->sam, $agency] = $agentOf('Sam Lee');
    [$this->kim] = $agentOf('Kim Ray');
    $this->home = app(Listings::class)->save(new Listing(['agency_id' => $agency->id, 'agent_id' => $this->sam->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 700000, 'beds' => 3, 'features' => [], 'headline' => 'A home', 'description' => 'Gas heating.', 'notes' => [], 'published_at' => now()], null);
    $this->ask = fn (string $question, array $with = []) => $this->postJson('/assistant/ask', ['question' => $question, 'chat' => 'chat-0001', ...$with])->assertOk()->json();
    $this->book = function (string $kind, int $id, string $about, array $with = []) {
        $form = $this->getJson("/assistant/calls/{$kind}/{$id}")->assertOk()->json();

        return $this->postJson("/assistant/calls/{$kind}/{$id}", ['name' => 'Jo Citizen', 'phone' => '0412 345 678', 'email' => 'jo@example.com', 'about' => $about, 'at' => $form['slots'][0], 'agree' => true, 'agreement' => $form['agreement'], 'chat' => 'chat-0001', ...$with]);
    };
    // Opens someone's own link, as a visitor in a browser does.
    $this->follow = function (User $by, string $path): string {
        $token = str()->afterLast((string) $this->actingAs($by)->postJson('/shares', ['path' => $path, 'title' => 'A page'])->json('link'), '/');
        auth()->logout();
        $this->withCredentials()->withCookie('sre_share', $token);

        return $token;
    };
});

it('answers any question with general information, and says so', function (): void {
    $this->written = 'Ask for quotes from three movers [G]. Pack a box for the first night [G].';
    $answer = ($this->ask)('How do I plan a move with two cats?', ['talk' => [['q' => 'Hi there', 'a' => 'Hello, my email is jo@example.com']]]);
    expect($answer['state'])->toBe('answered')->and($answer['text'])->toBe('Ask for quotes from three movers. Pack a box for the first night.')->and($answer['note'])->toStartWith('General information')->and($answer['ai'])->toBeTrue();
    expect($this->facts[0])->toContain('Hi there')->not->toContain('jo@example.com')->and($this->rules[0])->toContain('a visitor');
    expect(DB::table('ai_answers')->value('is_general'))->toBeTrue();
});

it('explains tax, loans and law in general, and points to someone who may advise', function (string $question, string $who): void {
    $this->written = 'It works the same way for most people [G].';
    $answer = ($this->ask)($question);
    expect($answer['state'])->toBe('answered')->and($answer['note'])->toStartWith('General information only.')->toContain($who);
    $this->written = null;
    expect(($this->ask)($question.' please')['state'])->toBe('refused');
})->with([['How does stamp duty work?', 'accountant'], ['How do home loans work?', 'broker'], ['What does a conveyancer do?', 'solicitor']]);

it('never lets general knowledge give a value, a rate, a promise or a word about people', function (): void {
    $this->written = 'It is worth $900,000 [G].';
    expect(($this->ask)('What is my house worth?')['state'])->toBe('refused');
    expect(($this->ask)('Is Lara a safe area?')['state'])->toBe('refused');
    foreach (['It costs $900 [G].', 'Rates are about 6 per cent [G].', 'I will book it for you [G].', 'See www.example.com [G].', 'Nobody marked this one.'] as $at => $bad) {
        $this->written = $bad;
        expect(($this->ask)('How do I paint a wall in room '.chr(65 + $at).'?')['ai'])->toBeFalse();
    }
    expect(Numbers::madeUpMoney('About $1,200 or 5%.', 'It costs $1,200'))->toBe(['5']);
});

it('sends a question about a home to the agent of that home, and one about selling to the person of the link', function (): void {
    ($this->follow)($this->kim, "/property/{$this->home->id}");
    $here = ['home' => $this->home->id];
    expect($this->getJson("/assistant/who?home={$this->home->id}")->json('person.name'))->toBe('Sam Lee')->and($this->getJson('/assistant/who')->json('person.name'))->toBe('Kim Ray');
    expect(($this->ask)('Can someone call me?', $here)['call'])->toMatchArray(['about' => 'home', 'kind' => 'home', 'id' => $this->home->id, 'label' => 'Book a call with Sam Lee']);
    expect(($this->ask)('I want to sell my home', $here)['call'])->toMatchArray(['about' => 'sell', 'kind' => 'agent', 'id' => $this->kim->id]);
});

it('gives a value question to an agent, and never a number', function (): void {
    $call = ($this->ask)('What is my house worth?')['call'];
    expect($call)->toMatchArray(['about' => 'sell', 'kind' => null, 'label' => 'Choose an agent to call you']);
    expect(($this->ask)('How much can I earn from sharing?')['call'])->toBeNull();
});

it('books a call, makes one lead for one person, and takes the time away', function (): void {
    $slot = $this->getJson("/assistant/calls/agent/{$this->sam->id}")->json('slots.0');
    $made = ($this->book)('agent', $this->sam->id, 'sell', ['words' => 'A 3 bed in Lara'])->assertOk()->json();
    $lead = Lead::query()->sole();
    expect($lead->agent_id)->toBe($this->sam->id)->and($lead->about)->toBe('Selling a home')->and($lead->message)->toContain('Call booked: Monday 3 May, 9:00 am (Melbourne time).')->toContain('A 3 bed in Lara')->and($lead->agreed)->toBe('Send my details to Sam Lee at Sam Lee Realty, so they can call me. Social Real Estate gives them to nobody else.')->and($lead->reasons)->toContain('Booked a call')->and($lead->remind_of)->toBe('Call Jo Citizen: 0412 345 678');
    expect($this->getJson("/assistant/calls/agent/{$this->sam->id}")->json('slots'))->not->toContain($slot);
    ($this->book)('agent', $this->sam->id, 'sell', ['at' => $slot])->assertJsonValidationErrors('at');
    $this->get($made['link'])->assertInertia(fn ($page) => $page->component('assistant/call')->where('call.with', 'Sam Lee at Sam Lee Realty')->where('call.isOff', false));
    $this->get($made['link'].'/calendar.ics')->assertOk()->assertSee('BEGIN:VCALENDAR', false);
    $this->post($made['link'].'/cancel')->assertRedirect();
    expect(Call::query()->sole()->status)->toBe('cancelled')->and($lead->refresh()->remind_at)->toBeNull();
    $this->post($made['link'].'/cancel')->assertStatus(409);
    expect($this->getJson("/assistant/calls/agent/{$this->sam->id}")->json('slots'))->toContain($slot);
});

it('needs a number, a yes and the true words', function (): void {
    ($this->book)('agent', $this->sam->id, 'sell', ['phone' => ''])->assertJsonValidationErrors('phone');
    ($this->book)('agent', $this->sam->id, 'sell', ['agree' => false])->assertJsonValidationErrors('agree');
    ($this->book)('agent', $this->sam->id, 'sell', ['agreement' => 'Send it to everyone'])->assertJsonValidationErrors('agreement');
    ($this->book)('agent', $this->sam->id, 'sell', ['company_url' => 'x'])->assertOk();
    $this->getJson('/assistant/calls/agent/999999')->assertNotFound();
    expect(Lead::query()->count())->toBe(0)->and(Call::query()->count())->toBe(0);
});

it('never offers a time when the agent shows a home', function (): void {
    DB::table('listing_visits')->insert(['listing_id' => $this->home->id, 'starts_at' => '2027-05-02 23:00:00+00', 'ends_at' => '2027-05-02 23:30:00+00']);
    expect($this->getJson("/assistant/calls/agent/{$this->sam->id}")->json('slots.0'))->toStartWith('2027-05-02T23:30:00');
});

it('sends a call about joining to SRE, with the phone number', function (): void {
    $answer = ($this->ask)('How do I join as an agent?');
    expect($answer['text'])->toContain('no monthly fee')->and($answer['steps'][0]['href'])->toBe('/join?role=agent')->and($answer['call'])->toMatchArray(['kind' => 'sre', 'label' => 'Book a call with SRE'])->and($answer['invite'])->toBeNull();
    $link = ($this->book)('sre', 0, 'join')->assertOk()->json('link');
    expect(Lead::query()->count())->toBe(0)->and(DB::table('threads')->where('kind', 'support')->value('about'))->toBe('Call Jo Citizen: Joining Social Real Estate')->and(DB::table('thread_messages')->value('words'))->toContain('0412 345 678');
    $this->post("{$link}/cancel");
    expect(DB::table('thread_messages')->where('side', 'event')->value('words'))->toContain('cancelled the call');
});

it('invites to join once, after the second useful answer, and never a member', function (): void {
    $here = ['home' => $this->home->id];
    $asked = array_map(fn (string $one): ?array => ($this->ask)($one, $here)['invite'], ['What is the price?', 'How many bedrooms?', 'What is the price now?']);
    expect($asked[0])->toBeNull()->and($asked[1]['href'])->toStartWith('/join')->and($asked[2])->toBeNull();
    $this->actingAs(User::factory()->create());
    expect(($this->ask)('What is the price?', [...$here, 'chat' => 'chat-0002'])['invite'])->toBeNull()->and(($this->ask)('How many bedrooms?', [...$here, 'chat' => 'chat-0002'])['invite'])->toBeNull();
});

it('lets the agent answer once for everyone, and only on their own homes', function (): void {
    $here = ['home' => $this->home->id];
    expect(($this->ask)('What are the council rates?', $here)['state'])->toBe('unknown');
    ($this->ask)('what are the council rates?', $here);
    $gap = (int) DB::table('ai_answers')->max('id');
    $this->actingAs($this->sam)->get('/my-assistant')->assertInertia(fn ($page) => $page->has('gaps', 1)->where('gaps.0.times', 2)->where('gaps.0.id', $gap)->where('numbers.chats', 1));
    $this->actingAs($this->kim)->post('/my-assistant/answers', ['gap' => $gap, 'answer' => 'Lies'])->assertNotFound();
    $this->actingAs($this->sam)->post('/my-assistant/answers', ['gap' => $gap, 'answer' => 'About $1,900 a year.'])->assertRedirect();
    $this->actingAs($this->sam)->get('/my-assistant')->assertInertia(fn ($page) => $page->has('gaps', 0)->has('replies', 1));
    auth()->logout();
    expect(($this->ask)('What are the council rates here?', $here)['text'])->toBe('About $1,900 a year.');
    expect(($this->ask)('What are the water rates?', $here)['state'])->toBe('unknown');
    $reply = (int) DB::table('assistant_replies')->value('id');
    $this->actingAs($this->kim)->delete("/my-assistant/answers/{$reply}")->assertNotFound();
    $this->actingAs($this->sam)->delete("/my-assistant/answers/{$reply}")->assertRedirect();
    expect(DB::table('assistant_replies')->count())->toBe(0);
});

it('shows each person what came through them, and the name only to the one who calls', function (): void {
    $member = User::factory()->create();
    ($this->follow)($member, "/property/{$this->home->id}");
    ($this->ask)('What is the price?', ['home' => $this->home->id]);
    ($this->book)('home', $this->home->id, 'home', ['home' => $this->home->id])->assertOk();
    $lead = Lead::query()->sole();
    $lead->update(['stage_id' => Stage::query()->where(['board' => $lead->board, 'kind' => 'won'])->value('id')]);
    $page = $this->actingAs($member)->get('/my-assistant')->assertInertia(fn ($page) => $page->where('numbers.chats', 1)->where('numbers.calls', 1)->where('numbers.won', 1)->has('coming', 0)->has('others', 1)->where('others.0.with', 'Sam Lee at Sam Lee Realty'));
    expect($page->getContent())->not->toContain('Jo Citizen');
    $this->actingAs($this->sam)->get('/my-assistant')->assertInertia(fn ($page) => $page->has('coming', 1)->where('coming.0.name', 'Jo Citizen')->where('places.0.title', '1 Bay Rd, Lara VIC 3212')->where('places.0.won', 1));
    $this->actingAs($this->kim)->get('/my-assistant')->assertInertia(fn ($page) => $page->has('coming', 0)->has('others', 0)->where('numbers.chats', 0));
});

it('lets an agent choose hours, switch calls off and cancel with a reason', function (): void {
    $this->actingAs($this->sam)->put('/my-assistant/hours', ['on' => true, 'state' => 'WA', 'days' => [2 => ['10:00', '11:00']]])->assertRedirect();
    expect($this->getJson("/assistant/calls/agent/{$this->sam->id}")->json())->toMatchArray(['zone' => 'Australia/Perth', 'slots' => ['2027-05-04T02:00:00+00:00', '2027-05-04T02:30:00+00:00']]);
    ($this->book)('agent', $this->kim->id, 'buy')->assertOk();
    $call = Call::query()->sole();
    $this->actingAs($this->sam)->post("/my-assistant/calls/{$call->id}/cancel", ['reason' => 'I am ill'])->assertNotFound();
    $this->actingAs($this->kim)->post("/my-assistant/calls/{$call->id}/cancel", ['reason' => 'I am ill'])->assertRedirect();
    expect($call->refresh()->reason)->toBe('I am ill');
    $this->actingAs($this->sam)->put('/my-assistant/hours', ['on' => false, 'state' => 'VIC', 'days' => []])->assertRedirect();
    expect($this->getJson("/assistant/calls/agent/{$this->sam->id}")->json('slots'))->toBe([]);
    $this->actingAs(User::factory()->create())->put('/my-assistant/hours', ['on' => true, 'state' => 'VIC', 'days' => []])->assertForbidden();
});

it('knows what someone is after from plain words', function (string $question, ?string $wish): void {
    expect(Wish::of($question, false))->toBe($wish);
})->with([['I want to sell my house', 'sell'], ['What is my home worth?', 'sell'], ['Can you manage my rental?', 'manage'], ['Can someone call me back?', 'other'], ['How do I join?', 'join'], ['I need a buyers agent', 'buy'], ['3 bed homes under $800k', null], ['When can I see it?', null], ['How do refunds work?', null]]);

it('says yes to someone who wants a call, and answers someone who asks how', function (): void {
    expect(($this->ask)('Can someone call me?')['text'])->toStartWith('Yes. Choose a time')->and(($this->ask)('I want to sell my home')['text'])->toEndWith('You choose who.');
    $this->written = 'Tidy the garden [G].';
    $how = ($this->ask)('How do I get my home ready to sell?');
    expect($how['text'])->toBe('Tidy the garden.')->and($how['call']['about'])->toBe('sell');
});

it('knows the agent whose page is open, and their homes', function (): void {
    $page = ['page' => $this->sam->id];
    $homes = ($this->ask)('What homes does Sam have?', $page);
    expect($homes['text'])->toBe('Sam has 1 home for sale and 0 for rent.')->and(array_column($homes['homes'], 'id'))->toBe([$this->home->id]);
    $this->written = 'Sam works at Sam Lee Realty [1].';
    expect(($this->ask)('Where does Sam work?', $page)['sources'][0]['href'])->toStartWith('/agent/sam-lee');
});

it('opens the chat from a personal link, and only then', function (): void {
    $token = ($this->follow)($this->sam, '/');
    $this->get("/s/{$token}?ask=1")->assertRedirect('/?ask=1');
    $this->get("/s/{$token}")->assertRedirect('/');
});

it('books a call by video, with one link for both', function (): void {
    app(Features::class)->change('module.meet', Audience::Everyone, 'test');
    // Without a room there is no choice, and asking for one still books a call by phone.
    $this->getJson("/assistant/calls/agent/{$this->sam->id}")->assertJson(['video' => false]);
    ($this->book)('agent', $this->sam->id, 'sell', ['video' => true])->assertOk();
    expect(Call::query()->sole()->by_video)->toBeFalse();

    DB::table('meet_links')->insert(['user_id' => $this->sam->id, 'link' => 'https://meet.google.com/abc-defg-hij']);
    $this->getJson("/assistant/calls/agent/{$this->sam->id}")->assertJson(['video' => true]);
    $made = ($this->book)('agent', $this->sam->id, 'sell', ['video' => true, 'email' => 'other@example.com', 'phone' => '0499 111 222'])->assertOk()->json('link');
    $call = Call::query()->latest('id')->first();
    $room = $call->room();
    expect($room)->toContain('/meet/')->and(Lead::query()->latest('id')->value('message'))->toContain("By video: {$room}")->and(str_replace("\r\n ", '', $call->invite()['text']))->toContain($room);
    $this->get($made)->assertInertia(fn ($page) => $page->where('call.video', $room));
    $this->actingAs($this->sam)->get('/my-assistant')->assertInertia(fn ($page) => $page->where('coming.1.video', $room)->where('coming.0.video', null));
    auth()->logout();
    $this->post("{$made}/cancel");
    $this->get((string) parse_url($room, PHP_URL_PATH))->assertInertia(fn ($page) => $page->where('room.state', 'off'));
});
