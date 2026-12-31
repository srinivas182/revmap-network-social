<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Feeds\CompareHomes;
use App\Modules\Feeds\Connection;
use App\Modules\Feeds\Crm;
use App\Modules\Feeds\EagleAccount;
use App\Modules\Feeds\Inbox;
use App\Modules\Feeds\Item;
use App\Modules\Feeds\Question;
use App\Modules\Feeds\Wish;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Status;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('media');
    Mail::fake();
    app(Features::class)->change('feeds.self-service', Audience::Everyone, 'test');
    app(Features::class)->change('feeds.eagle', Audience::Everyone, 'test');
    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $this->member = app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->owner->forceFill(['last_role' => (string) $this->member->id, 'two_step' => false])->save();
    $this->link = fn (string $crm = 'eagle', string $code = 'BAY1'): Connection => Connection::query()->create(['agency_id' => $this->agency->id, 'crm' => $crm, 'code' => $code]);
    $this->home = fn (string $id, string $inside = '', string $status = 'current', string $time = '2026-12-20-10:00:00', string $code = 'BAY1', string $category = 'House'): string => "<propertyList><residential modTime=\"{$time}\" status=\"{$status}\"><agentID>{$code}</agentID><uniqueID>{$id}</uniqueID><category name=\"{$category}\"/><address><streetNumber>1</streetNumber><street>Bay Road</street><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address><headline>A home</headline>{$inside}</residential></propertyList>";
    $this->take = fn (string $xml) => app(Inbox::class)->take($xml, 'by-hand');
});

it('connects an agency by itself, and moves on when the first listing arrives', function (): void {
    $this->actingAs($this->owner)->get('/crm')->assertOk()->assertInertia(fn ($page) => $page->component('feeds/crm')->has('connections', 0)->where('mayConnect', true));
    $this->post('/crm', ['crm' => 'eagle'])->assertRedirect('/crm?step='.Connection::query()->latest('id')->value('id'));
    $this->post('/crm', ['crm' => 'eagle']);
    $connection = Connection::query()->sole();
    expect($connection->code)->toMatch('/^SRE[A-Z2-9]{5}$/')->and(DB::table('feed_connections')->value('token'))->not->toContain((string) $connection->token);
    $this->get('/crm')->assertInertia(fn ($page) => $page->where('connections.0.firstAt', null)->where('connections.0.link', null));

    ($this->take)(($this->home)('1', code: $connection->code));
    $this->get('/crm')->assertInertia(fn ($page) => $page->whereNot('connections.0.firstAt', null)->where('live', 1)->has('needing', 1));
    // A second CRM now would show every home twice, so SRE does that move.
    $this->delete("/crm/{$connection->id}")->assertStatus(422);
});

it('opens only the CRMs that are ready, and emails agencies that waited', function (): void {
    $this->actingAs($this->owner)->post('/crm', ['crm' => 'rex'])->assertStatus(422);
    $this->post('/crm/wish', ['crm' => 'rex']);
    $this->artisan('feeds:watch');
    Mail::assertNothingOutgoing();
    app(Features::class)->change('feeds.rex', Audience::Everyone, 'test');
    $this->artisan('feeds:watch');
    $this->artisan('feeds:watch');
    Mail::assertQueued(LetterMail::class, 1);
    expect(Wish::query()->sole()->told_at)->not->toBeNull();

    // Rex takes the request only from us.
    $this->post('/crm', ['crm' => 'rex'])->assertRedirect();
    $connection = Connection::query()->sole();
    expect($connection->asked_at)->not->toBeNull();
    $this->actingAs(staff())->put("/admin/feeds/{$connection->id}", ['ready' => true]);
    expect($connection->refresh()->ready_at)->not->toBeNull();
});

it('hides the page while its switch is off, and keeps other people out', function (): void {
    $connection = ($this->link)();
    $agent = User::factory()->create();
    $agentRole = app(People::class)->add($agent, Role::Agent, $this->agency, 'active');
    $agentRole->update(['permissions' => ['crm']]);
    $agent->forceFill(['last_role' => (string) $agentRole->id])->save();
    $this->actingAs($agent)->get('/crm')->assertOk()->assertInertia(fn ($page) => $page->where('mayManage', false));
    $this->post('/crm', ['crm' => 'eagle'])->assertForbidden();

    Membership::query()->whereKey($agentRole->id)->update(['permissions' => '["listings"]']);
    $this->actingAs($agent->refresh())->get('/crm')->assertForbidden();

    $other = User::factory()->create();
    $second = Agency::query()->create(['name' => 'Other Realty', 'owner_id' => $other->id]);
    $role = app(People::class)->add($other, Role::Agency, $second, 'active');
    $other->forceFill(['last_role' => (string) $role->id])->save();
    $this->actingAs($other)->post("/crm/{$connection->id}/check")->assertNotFound();
    $this->delete("/crm/{$connection->id}")->assertNotFound();

    app(Features::class)->change('feeds.self-service', Audience::Off, 'test');
    $this->actingAs($this->owner)->get('/crm')->assertNotFound();
});

it('shows the same question from two CRMs once, and one answer is for both', function (): void {
    $first = ($this->link)();
    $second = ($this->link)('other', 'BAY2');
    ($this->take)(($this->home)('1', category: 'Granny Palace'));
    ($this->take)(str_replace('Bay Road', 'Hill Road', ($this->home)('2', code: 'BAY2', category: 'granny palace')));
    expect(Question::query()->whereIn('connection_id', [$first->id, $second->id])->where('kind', 'type')->count())->toBe(2);
    $shown = $this->actingAs($this->owner)->get('/crm')->assertOk()->inertiaProps('questions');
    expect($shown)->toHaveCount(1)->and($shown[0]['homes'])->toBe(2);
    $this->put("/crm/questions/{$shown[0]['id']}", ['answer' => 'Studio'])->assertSessionHas('message', 'Thank you. We fixed 2 homes and will remember it.');
    expect(Question::query()->pluck('answer')->unique()->all())->toBe(['Studio'])->and($this->get('/crm')->inertiaProps('questions'))->toHaveCount(1);
});

it('asks once about a type it does not know, fixes every home, and remembers', function (): void {
    ($this->link)();
    ($this->take)(($this->home)('1', category: 'Granny Palace'));
    ($this->take)(($this->home)('2', category: 'granny palace'));
    $question = Question::query()->sole();
    expect(Listing::query()->pluck('category')->unique()->all())->toBe(['Other'])->and($question->words())->toContain('Granny Palace');

    $this->actingAs($this->owner)->put("/crm/questions/{$question->id}", ['answer' => 'Castle'])->assertSessionHasErrors('answer');
    $this->put("/crm/questions/{$question->id}", ['answer' => 'Studio'])->assertSessionHas('message', 'Thank you. We fixed 2 homes and will remember it.');
    expect(Listing::query()->pluck('category')->unique()->all())->toBe(['Studio'])->and(Listing::query()->first()->notes)->toBe([]);

    ($this->take)(($this->home)('3', category: 'Granny Palace'));
    ($this->take)(($this->home)('1', '<price>5</price>', time: '2026-12-21', category: 'Granny Palace'));
    expect(Listing::query()->where('category', 'Studio')->count())->toBe(3)->and(Question::query()->count())->toBe(1);

    // The agency corrects it in the CRM, so the question no longer holds that home.
    ($this->take)(($this->home)('3', time: '2026-12-22', category: 'House'));
    $this->put("/crm/questions/{$question->id}", ['answer' => 'Flat']);
    expect(Listing::query()->where('external_id', '3')->value('category'))->toBe('House')->and(Listing::query()->where('category', 'Flat')->count())->toBe(2);
});

it('never puts a home on the market when it does not understand the status', function (): void {
    ($this->link)();
    ($this->take)(($this->home)('1', status: 'appraisal'));
    expect(Listing::query()->sole()->status)->toBe(Status::Draft)->and(Listing::query()->sole()->published_at)->toBeNull();
    $this->actingAs($this->owner)->put('/crm/questions/'.Question::query()->value('id'), ['answer' => 'active']);
    expect(Listing::query()->sole()->status)->toBe(Status::Active)->and(Listing::query()->sole()->published_at)->not->toBeNull();
    ($this->take)(($this->home)('2', status: 'appraisal'));
    expect(Listing::query()->where('external_id', '2')->sole()->status)->toBe(Status::Active);
});

it('asks who an agent is, and gives them their homes', function (): void {
    ($this->link)();
    $agent = '<listingAgent id="1"><name>Sam Lee</name><email>sam@old.test</email></listingAgent>';
    ($this->take)(($this->home)('1', $agent));
    $question = Question::query()->sole();
    $this->actingAs($this->owner)->put("/crm/questions/{$question->id}", ['answer' => '999999'])->assertSessionHasErrors('answer');
    $this->put("/crm/questions/{$question->id}", ['answer' => (string) $this->owner->id]);
    ($this->take)(($this->home)('2', $agent));
    expect(Listing::query()->pluck('agent_id')->all())->toBe([$this->owner->id, $this->owner->id]);

    Membership::query()->whereKey($this->member->id)->update(['status' => 'ended']);
    ($this->take)(($this->home)('3', $agent));
    expect(Listing::query()->where('external_id', '3')->value('agent_id'))->toBeNull();
});

it('takes any agency code from a private link, but never another agency\'s', function (): void {
    $mine = ($this->link)();
    $address = $mine->newLink();
    $owner = User::factory()->create();
    $theirs = Agency::query()->create(['name' => 'Other Realty', 'owner_id' => $owner->id]);
    Connection::query()->create(['agency_id' => $theirs->id, 'crm' => 'eagle', 'code' => 'THEIRS']);

    $this->call('POST', $address, content: ($this->home)('1', code: 'XNWXNW'))->assertAccepted();
    $this->call('POST', $address, content: ($this->home)('2', code: 'THEIRS'))->assertAccepted();
    expect(Listing::query()->sole()->agency_id)->toBe($this->agency->id)->and(Item::query()->where('code', 'THEIRS')->value('status'))->toBe('nobody');
});

it('passes the same files for every CRM', function (string $crm): void {
    Http::fake();
    ($this->link)($crm, 'SAMPLE1');
    foreach (['residential', 'mixed', 'residential'] as $file) {
        ($this->take)((string) file_get_contents(base_path("tests/Fixtures/reaxml/{$file}.xml")));
    }
    expect(Listing::query()->count())->toBe(4)->and(Item::query()->where('status', 'failed')->count())->toBe(0)->and(Item::query()->where('status', 'same')->count())->toBe(1);
})->with(array_column(Crm::cases(), 'value'));

it('emails the steps to the office', function (): void {
    $connection = ($this->link)();
    $this->actingAs($this->owner)->post("/crm/{$connection->id}/email", ['email' => 'office@example.test'])->assertSessionHas('message');
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('office@example.test') && str_contains(implode(' ', $mail->letter->lines), 'BAY1'));
});

it('warns SRE once when a feed stops, and says when it works again', function (): void {
    app(Settings::class)->set('feeds.alert-email', 'ops@example.test', 'test');
    $connection = ($this->link)();
    $connection->update(['last_received_at' => now()->subHours(60), 'first_received_at' => now()->subDays(30), 'usual_hours' => 10]);
    $slow = ($this->link)('vault', 'BAY2');
    $slow->update(['last_received_at' => now()->subHours(60), 'first_received_at' => now()->subDays(30), 'usual_hours' => 70]);

    $this->artisan('feeds:watch');
    $this->artisan('feeds:watch');
    expect($connection->refresh()->alert)->toBe('quiet')->and($slow->refresh()->alert)->toBeNull();
    Mail::assertQueued(LetterMail::class, 1);

    ($this->take)(($this->home)('1'));
    $this->artisan('feeds:watch');
    expect($connection->refresh()->alert)->toBeNull();
    Mail::assertQueued(LetterMail::class, 2);
});

it('notices a whole CRM that has stopped in work hours', function (): void {
    app(Settings::class)->set('feeds.alert-email', 'ops@example.test', 'test');
    $this->travelTo('2026-12-23 04:00:00'); // Wednesday, 3 pm in Melbourne
    foreach (range(1, 5) as $n) {
        ($this->link)('rex', "R{$n}")->update(['last_received_at' => now()->subHours(5)]);
    }
    $this->artisan('feeds:watch');
    $this->artisan('feeds:watch');
    Mail::assertQueued(LetterMail::class, 1);
});

it('learns how often an agency usually sends', function (): void {
    $connection = ($this->link)();
    ($this->take)(($this->home)('1'));
    $row = (array) DB::table('feed_items')->first();
    foreach (range(1, 8) as $day) {
        DB::table('feed_items')->insert([...array_diff_key($row, ['id' => 1]), 'created_at' => now()->subDays($day)]);
    }
    $this->artisan('feeds:nightly');
    expect($connection->refresh()->usual_hours)->toBe(24);
});

describe('the nightly compare', function (): void {
    beforeEach(function (): void {
        $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'eagle' ? ['client_id' => 'a', 'client_secret' => 'b'] : null);
        $this->eagle = fn (array $pages) => Http::fake(['*/partner_graphql/token' => Http::response(['data' => ['token' => 'pass']]), '*/partner_graphql' => Http::sequence(array_map(fn (array $ids, int $at): array => ['data' => ['properties' => ['nodes' => array_map(fn (string $id): array => ['id' => $id, 'formattedAddress' => "{$id} Bay Road"], $ids), 'pageInfo' => ['hasNextPage' => $at < count($pages) - 1, 'endCursor' => "c{$at}"]]]], $pages, array_keys($pages)))]);
        $this->connection = ($this->link)();
        $this->connection->update(['account' => '77']);
        foreach (['1', '2'] as $id) {
            ($this->take)(($this->home)($id));
        }
    });

    it('finds homes that are missing or left behind, and removes nothing', function (): void {
        ($this->eagle)([['1'], ['3']]);
        $this->artisan('feeds:nightly');
        $result = $this->connection->refresh()->compared;
        expect($result['state'])->toBe('done')->and(array_column($result['missing'], 'id'))->toBe(['3'])->and(array_column($result['extra'], 'id'))->toBe(['2'])->and(Listing::query()->where('status', 'active')->count())->toBe(2);
        $this->actingAs($this->owner)->get('/crm')->assertInertia(fn ($page) => $page->has('connections.0.compared.missing', 1));
    });

    it('raises no alarm when Eagle uses other numbers', function (): void {
        ($this->eagle)([['900', '901']]);
        $this->artisan('feeds:nightly');
        expect($this->connection->refresh()->compared)->toMatchArray(['state' => 'unlike', 'missing' => []]);
    });

    it('never reads a half answer as homes that are gone', function (): void {
        Http::fake(['*/partner_graphql/token' => Http::response(['data' => ['token' => 'pass']]), '*/partner_graphql' => Http::response(['errors' => [['message' => 'no']]])]);
        expect(fn () => app()->call([new CompareHomes($this->connection->id), 'handle']))->toThrow(RuntimeException::class);
        expect($this->connection->refresh()->compared)->toBeNull();
    });

    it('does nothing without keys', function (): void {
        $this->mock(Credentials::class)->shouldReceive('for')->andReturnNull();
        expect(CompareHomes::possible($this->connection, app(EagleAccount::class)))->toBeFalse();
    });
});

it('collects from Soldly by its address, reads an unchanged file once, and says what has gone', function (): void {
    app(Features::class)->change('feeds.soldly', Audience::Everyone, 'test');
    $feed = fn (string $date, string $homes): string => '<?xml version="1.0"?><!DOCTYPE propertyList SYSTEM "x.dtd"><propertyList date="'.$date.'">'.$homes.'</propertyList>';
    $one = fn (string $id, string $number, string $email = 'listing-a@mail.example.test'): string => "<residential modTime=\"2026-12-20-10:00:00\" status=\"current\"><agentID>bay-realty</agentID><uniqueID>{$id}</uniqueID><listingAgent id=\"1\"><name>Olivia Owner</name><email>{$email}</email></listingAgent><category name=\"House\"/><address><streetNumber>{$number}</streetNumber><street>Bay Road</street><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address><headline>Home</headline></residential>";
    $address = 'https://1.1.1.1/feeds/'.str_repeat('a', 48).'.xml';
    Http::fakeSequence()->push('<html>no</html>')->push('', 404)->push($feed('1', $one('S1', '1').$one('S2', '3', 'listing-b@mail.example.test')))->push($feed('2', $one('S1', '1').$one('S2', '3', 'listing-b@mail.example.test')))->push($feed('3', $one('S1', '1')))->push('', 500)->push('', 500)->push('', 500);

    $this->actingAs($this->owner)->post('/crm', ['crm' => 'soldly']);
    $link = Connection::query()->sole();
    $this->put("/crm/{$link->id}/address", ['address' => 'http://1.1.1.1/a.xml'])->assertSessionHasErrors('address');
    $this->put("/crm/{$link->id}/address", ['address' => 'https://127.0.0.1/a.xml'])->assertSessionHasErrors('address');
    $this->put("/crm/{$link->id}/address", ['address' => $address])->assertSessionHasErrors(['address' => 'This address does not give a ReaXML file. Please choose REAXML in your CRM.']);
    $this->put("/crm/{$link->id}/address", ['address' => $address])->assertSessionHasErrors(['address' => 'We could not open this address. Please copy it again.']);
    $this->put("/crm/{$link->id}/address", ['address' => $address])->assertSessionHasNoErrors();

    expect(Listing::query()->count())->toBe(2)->and(DB::table('feed_connections')->value('collect_from'))->not->toContain('1.1.1.1')
        // One person, one question, although Soldly writes another address for each home.
        ->and(Question::query()->where('kind', 'agent')->count())->toBe(1);
    $this->get('/crm')->assertInertia(fn ($page) => $page->where('connections.0.collectsFrom', '1.1.1.1')->where('connections.0.homes', 2)->missing('connections.0.collect_from'));

    $this->artisan('feeds:collect-addresses');
    expect(Item::query()->count())->toBe(2);
    $this->artisan('feeds:collect-addresses');
    // Never removed by itself: the agency is told.
    expect(Item::query()->count())->toBe(2)->and(Listing::query()->count())->toBe(2)->and($link->refresh()->compared['extra'][0]['id'])->toBe('S2');

    foreach (range(1, 3) as $ignored) {
        $this->artisan('feeds:collect-addresses');
    }

    $this->artisan('feeds:watch');
    expect($link->refresh()->alert)->toBe('failing')->and($link->collect_problem)->toBe('Your CRM did not answer. We keep trying.');
});

it('shows a home in two CRMs once, and moves it when the old CRM is paused', function (): void {
    app(Features::class)->change('feeds.soldly', Audience::Everyone, 'test');
    $eagle = ($this->link)();
    ($this->take)(($this->home)('100', '<price>500000</price>'));
    $soldly = ($this->link)('soldly', 'SOLD1');
    $abbreviated = str_replace('Bay Road', 'Bay Rd', ($this->home)('S9', '<price>650000</price>', code: 'SOLD1'));
    ($this->take)($abbreviated);
    // The same number for another home must not overwrite the first.
    ($this->take)(str_replace('Bay Road', 'Hill Street', ($this->home)('100', code: 'SOLD1')));

    expect(Listing::query()->count())->toBe(2)->and(Listing::query()->where('street', 'Bay Road')->value('price'))->toBe(500000)->and(Item::query()->where('status', 'twin')->count())->toBe(1);

    $this->actingAs($this->owner)->put("/crm/{$eagle->id}", ['on' => false])->assertRedirect();
    $moved = Listing::query()->where('street', 'Bay Rd')->sole();
    expect(Listing::query()->count())->toBe(2)->and($moved->price)->toBe(650000)->and($moved->external_id)->toBe('S9')->and($moved->source)->toBe($soldly->source());
    ($this->take)(($this->home)('100', '<price>1</price>', time: '2026-12-23-10:00:00'));
    expect($moved->refresh()->price)->toBe(650000);

    // SRE's own pause cannot be undone by the agency.
    $eagle->refresh()->update(['paused_by' => 'sre']);
    $this->put("/crm/{$eagle->id}", ['on' => true])->assertStatus(422);
});

it('takes over a home typed in by hand, so it is not shown twice', function (): void {
    $typed = Listing::query()->create(['agency_id' => $this->agency->id, 'kind' => 'residential', 'is_rental' => false, 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220']);
    ($this->link)();
    ($this->take)(($this->home)('100'));
    ($this->take)(str_replace('<streetNumber>', '<subNumber>2</subNumber><streetNumber>', ($this->home)('101')));
    expect(Listing::query()->count())->toBe(2)->and($typed->refresh()->external_id)->toBe('100');
});

it('lets an agent connect a CRM of their own, and only their own', function (): void {
    $person = function (string $name): User {
        $user = User::factory()->create(['name' => $name]);
        $role = app(People::class)->add($user, Role::Agent, $this->agency, 'active');
        $user->forceFill(['last_role' => (string) $role->id, 'two_step' => false])->save();

        return $user;
    };
    [$mia, $sam] = [$person('Mia'), $person('Sam')];
    $agency = ($this->link)();
    $this->actingAs($mia)->post('/crm', ['crm' => 'eagle'])->assertForbidden();
    app(Features::class)->change('feeds.agents', Audience::Everyone, 'test');

    $this->post('/crm', ['crm' => 'eagle'])->assertRedirect('/crm?step='.Connection::query()->latest('id')->value('id'));
    $own = Connection::query()->where('user_id', $mia->id)->sole();
    $this->post("/crm/{$own->id}/upload", ['file' => UploadedFile::fake()->createWithContent('eagle.xml', ($this->home)('7', code: 'WHATEVER'))])->assertSessionHasNoErrors();
    expect(Listing::query()->sole()->agent_id)->toBe($mia->id);
    $this->get('/crm')->assertInertia(fn ($page) => $page->has('connections', 2)->where('files.0.homes', 1)->where('files.0.name', 'eagle.xml'));
    $this->put("/crm/{$agency->id}", ['on' => false])->assertForbidden();

    $this->actingAs($sam)->put("/crm/{$own->id}", ['on' => false])->assertNotFound();
    $this->get('/crm')->assertInertia(fn ($page) => $page->has('connections', 1)->has('files', 0));
    $this->actingAs($this->owner)->get('/crm')->assertInertia(fn ($page) => $page->has('connections', 2)->where('connections.0.person', 'Mia'));

    // After Mia leaves, her CRM brings nothing more.
    Membership::query()->where('user_id', $mia->id)->update(['status' => 'removed']);
    app(Inbox::class)->take(str_replace('Bay Road', 'New Road', ($this->home)('8')), 'by-hand', null, $own->refresh());
    expect(Listing::query()->count())->toBe(1)->and($own->refresh()->is_on)->toBeFalse();
});

it('takes a file from a CRM that is not open yet, and tells the agency when it opens', function (): void {
    $this->actingAs($this->owner)->post('/crm', ['crm' => 'rex', 'by_file' => true])->assertRedirect('/crm?step='.Connection::query()->latest('id')->value('id'));
    $link = Connection::query()->sole();
    $this->post("/crm/{$link->id}/upload", ['file' => UploadedFile::fake()->createWithContent('rex.xml', ($this->home)('7'))]);
    $this->post("/crm/{$link->id}/upload", ['file' => UploadedFile::fake()->createWithContent('rex.txt', 'x')])->assertSessionHasErrors('file');
    expect(Listing::query()->count())->toBe(1)->and($link->asked_at)->toBeNull()->and(Wish::query()->count())->toBe(1);
});

it('does not ask who someone is, and gives them their homes when they join', function (): void {
    ($this->link)();
    $agent = '<listingAgent id="1"><name>Wes Hill</name><email>wes@hill.test</email></listingAgent>';
    ($this->take)(($this->home)('1', $agent));
    $question = Question::query()->sole();
    expect($question->answer)->toBe('nobody')->and($question->answered_by)->toBeNull();
    $this->actingAs($this->owner)->get('/crm')->assertInertia(fn ($page) => $page->where('questions.0.answer', 'nobody'));

    $wes = User::factory()->create(['name' => 'Wes Hill', 'email' => 'wes@hill.test']);
    $role = app(People::class)->add($wes, Role::Agent, $this->agency, 'todo');
    app(People::class)->setStatus($role, 'active');
    expect(Listing::query()->sole()->agent_id)->toBe($wes->id);
});

it('uses an answer for every CRM of the agency', function (): void {
    ($this->link)();
    ($this->link)('other', 'BAY2');
    ($this->take)(($this->home)('1', category: 'Granny Palace'));
    $this->actingAs($this->owner)->put('/crm/questions/'.Question::query()->sole()->id, ['answer' => 'Studio']);
    ($this->take)(($this->home)('2', code: 'BAY2', category: 'Granny Palace'));
    expect(Question::query()->whereNull('answer')->count())->toBe(0)->and(Question::query()->latest('id')->value('answer'))->toBe('Studio')->and(Question::query()->count())->toBe(2);
});

it('knows the name of another CRM, and takes many files at once', function (): void {
    app(Features::class)->change('feeds.other', Audience::Everyone, 'test');
    $this->actingAs($this->owner)->post('/crm', ['crm' => 'other', 'name' => 'Box+Dice'])->assertRedirect();
    $connection = Connection::query()->sole();
    $this->get('/crm')->assertInertia(fn ($page) => $page->where('connections.0.crm', 'Box+Dice'));

    $file = fn (string $id): UploadedFile => UploadedFile::fake()->createWithContent("{$id}.xml", ($this->home)($id, code: $connection->code));
    $this->post("/crm/{$connection->id}/upload", ['files' => [$file('1'), UploadedFile::fake()->createWithContent('empty.xml', ' ')]])->assertSessionHasErrors(['file' => 'empty.xml is empty. Take it out and try again.']);
    $this->post("/crm/{$connection->id}/upload", ['files' => [$file('1'), $file('2')]])->assertSessionHas('message', 'We have your 2 files. The homes appear in a moment.');
    expect(Listing::query()->count())->toBe(2);
});
