<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Meet\Contracts\VideoRooms;
use App\Modules\Meet\MakeRoom;
use App\Modules\Meet\Room;
use App\Modules\Meet\Rooms;
use App\Modules\Meet\VideoLink;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Australia/Melbourne'));
    app(Features::class)->change('module.meet', Audience::Everyone, 'test');
    $this->agent = User::factory()->create(['name' => 'Mia Chen']);
    $this->agent->forceFill(['last_role' => (string) app(People::class)->add($this->agent, Role::Agent, null, 'active')->id])->save();
    // Stands in for the page Integrations, with the services that are on.
    $this->on = function (array $services): void {
        app()->instance(Credentials::class, new class($services) implements Credentials
        {
            /** @param array<string, array<string, string>> $services */
            public function __construct(private readonly array $services) {}

            public function for(string $service): ?array
            {
                return $this->services[$service] ?? null;
            }
        });
        app()->forgetInstance(VideoRooms::class);
    };
    $this->open = function (string $key = 'call.1', string $at = '2027-02-02 10:00', ?int $user = null): Room {
        $start = CarbonImmutable::parse($at, 'Australia/Melbourne')->utc();
        app(VideoRooms::class)->open($key, $user ?? $this->agent->id, 'Call about selling', 'Ben', $start, $start->addMinutes(30), 'Australia/Melbourne');

        return Room::query()->where('key', $key)->sole();
    };
    $this->zoom = ['account_id' => 'a', 'client_id' => 'b', 'client_secret' => 'c', 'hosts' => 'one@sre.test, two@sre.test'];
});

it('offers video only where there is a room for it', function (): void {
    ($this->on)([]);
    expect(app(VideoRooms::class)->offers($this->agent->id))->toBeFalse();
    $this->actingAs($this->agent)->put('/video', ['link' => 'https://evil.example/zoom.us/j/1'])->assertSessionHasErrors('link');
    $this->put('/video', ['link' => 'meet.google.com/abc-defg-hij'])->assertSessionHasNoErrors();
    expect(app(VideoRooms::class)->offers($this->agent->id))->toBeTrue()->and(app(VideoRooms::class)->offers(null))->toBeFalse()->and(DB::table('meet_links')->value('link'))->toBe('https://meet.google.com/abc-defg-hij');
    $this->put('/video', ['link' => ''])->assertSessionHasNoErrors();
    expect(app(VideoRooms::class)->offers($this->agent->id))->toBeFalse();
    app(Features::class)->change('module.meet', Audience::Off, 'test');
    ($this->on)(['zoom' => $this->zoom]);
    expect(app(VideoRooms::class)->offers($this->agent->id))->toBeFalse();
});

it('knows a room from an address that only looks like one', function (string $link, bool $isRoom): void {
    expect(VideoLink::isAt($link))->toBe($isRoom);
})->with([
    ['https://us02web.zoom.us/j/123?pwd=x', true], ['https://teams.live.com/meet/123', true], ['http://zoom.us/j/123', false], ['https://zoom.us.evil.test/j/123', false],
    ['https://evilzoom.us/j/123', false], ['https://zoom.us@evil.test/j/123', false], ['https://zoom.us:8443/j/123', false], ['https://zoom.us/', false], ['javascript:alert(1)', false],
]);

it('opens the door fifteen minutes before, for both, and writes down who came', function (): void {
    ($this->on)([]);
    DB::table('meet_links')->insert(['user_id' => $this->agent->id, 'link' => 'https://meet.google.com/abc-defg-hij']);
    $room = ($this->open)();
    $page = "/meet/{$room->token}";
    $this->get($page)->assertOk()->assertInertia(fn ($page) => $page->component('meet/door')->where('room.state', 'early')->where('room.isReady', true))->assertDontSee('abc-defg-hij');
    $this->get("{$page}/join")->assertRedirect($page);
    $this->travelTo(CarbonImmutable::parse('2027-02-02 09:46', 'Australia/Melbourne'));
    $this->get("{$page}/join")->assertRedirect('https://meet.google.com/abc-defg-hij');
    $this->actingAs($this->agent)->get($page)->assertInertia(fn ($page) => $page->where('room.isHost', true)->where('room.with', 'Ben')->where('room.isThere', true));
    $this->get("{$page}/join")->assertRedirect('https://meet.google.com/abc-defg-hij');
    expect($room->refresh()->guest_at)->not->toBeNull()->and($room->host_at)->not->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2027-02-02 12:00', 'Australia/Melbourne'));
    $this->get("{$page}/join")->assertRedirect($page);
    $this->get('/video')->assertInertia(fn ($page) => $page->where('numbers.month', 1)->where('numbers.both', 1));
    app(VideoRooms::class)->close('call.1');
    $this->get($page)->assertInertia(fn ($page) => $page->where('room.state', 'off'));
    $this->get('/meet/'.str_repeat('a', 40))->assertNotFound();
});

it('makes a Zoom meeting with a host who is free, and none when all are busy', function (): void {
    ($this->on)(['zoom' => $this->zoom]);
    $number = 0;
    Http::fake(['zoom.us/oauth/token' => Http::response(['access_token' => 't', 'scope' => 'meeting:write:meeting:admin']), 'api.zoom.us/*' => function () use (&$number) {
        return Http::response(['id' => ++$number, 'join_url' => "https://us02web.zoom.us/j/{$number}?pwd=x"]);
    }]);
    expect(($this->open)('call.1')->only(['service', 'host']))->toBe(['service' => 'zoom', 'host' => 'one@sre.test'])
        ->and(($this->open)('call.2', '2027-02-02 10:15')->host)->toBe('two@sre.test')->and(($this->open)('call.3', '2027-02-02 10:20')->link)->toBeNull()
        ->and(($this->open)('call.4', '2027-02-02 11:00')->host)->toBe('one@sre.test');
    // The address of a room is a key, so it is not readable in the database.
    expect((string) DB::table('meet_rooms')->where('key', 'call.1')->value('link'))->not->toContain('zoom.us');
    // The same booking at another time keeps our link and gets a new meeting.
    $before = Room::query()->where('key', 'call.1')->value('token');
    $moved = ($this->open)('call.1', '2027-02-03 10:00');
    expect($moved->token)->toBe($before)->and($moved->outside_id)->toBe('4');
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'one%40sre.test/meetings') && $request['settings']['join_before_host'] === true);
});

it('makes a Google Meet room as a machine, and takes no other address for one', function (): void {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    openssl_pkey_export($key, $private);
    ($this->on)(['google-meet' => ['key_file' => (string) json_encode(['client_email' => 'x@y.iam.gserviceaccount.com', 'private_key' => $private]), 'person' => 'video@sre.test']]);
    Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 't']), 'meet.googleapis.com/*' => Http::sequence()->push(['name' => 'spaces/1', 'meetingUri' => 'https://meet.google.com/aaa-bbbb-ccc'])->push(['name' => 'spaces/2', 'meetingUri' => 'https://evil.test/room'])]);
    expect(($this->open)()->only(['service', 'link']))->toBe(['service' => 'google-meet', 'link' => 'https://meet.google.com/aaa-bbbb-ccc']);
    Queue::fake();
    $room = ($this->open)('call.2');
    expect(fn () => (new MakeRoom($room->id))->handle(app(Rooms::class)))->toThrow(RuntimeException::class)->and($room->refresh()->link)->toBeNull();
});

it('tells people to call when no room opens', function (): void {
    ($this->on)(['zoom' => $this->zoom]);
    Http::fake(['*' => Http::response(status: 500)]);
    Queue::fake();
    $room = ($this->open)('call.1', '2027-02-01 10:10');
    $this->get("/meet/{$room->token}/join")->assertRedirect("/meet/{$room->token}")->assertSessionHas('message', 'The video room did not open. Please call by phone.');
});

it('forgets the guest and the address after thirty days', function (): void {
    ($this->on)([]);
    ($this->open)();
    $this->travel(20)->days();
    $this->artisan('meet:forget');
    expect(Room::query()->value('guest'))->toBe('Ben');
    $this->travel(20)->days();
    $this->artisan('meet:forget');
    expect(Room::query()->sole()->only(['guest', 'link', 'about']))->toBe(['guest' => null, 'link' => null, 'about' => 'Video call']);
});
