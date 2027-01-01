<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Stays\Block;
use App\Modules\Stays\Calendar;
use App\Modules\Stays\Ics;
use App\Modules\Stays\Nights;
use App\Modules\Stays\ReadCalendar;
use App\Modules\Stays\Stay;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo('2027-01-04 02:00:00');
    app(Features::class)->change('module.stays', Audience::Everyone, 'test');
    $this->emily = User::factory()->create(['name' => 'Emily Stone']);
    app(Memberships::class)->join($this->emily, Role::Host);
    $this->stay = Stay::query()->create(['user_id' => $this->emily->id, 'slug' => 'garden', 'status' => 'live', 'title' => 'Garden', 'kind' => 'House', 'suburb' => 'Torquay', 'state' => 'VIC', 'guests' => 4, 'prices' => ['1' => 200, '2' => 380], 'site_link' => 'https://www.garden.com.au']);
    $this->nights = fn (): array => app(Nights::class)->taken($this->stay);
    $this->close = fn (string $first, string $leave, bool $open = false) => $this->actingAs($this->emily)->post("/host/stays/{$this->stay->id}/nights", ['first' => $first, 'leave' => $leave, 'open' => $open]);
    $this->file = fn (string ...$events): string => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n".implode('', array_map(fn (string $one): string => "BEGIN:VEVENT\r\n{$one}\r\nEND:VEVENT\r\n", $events))."END:VCALENDAR\r\n";
    // A name of a real site, so our check of the address lets it through. Nothing is asked of it.
    $this->link = 'https://93.184.215.14/calendar/123.ics?s=secret';
});

it('closes and opens nights, and joins what touches', function (): void {
    ($this->close)('2027-01-10', '2027-01-15')->assertSessionHasNoErrors();
    ($this->close)('2027-01-15', '2027-01-17');
    expect(Block::query()->count())->toBe(1)->and(($this->nights)())->toHaveCount(7);
    ($this->close)('2027-01-12', '2027-01-13', open: true);
    expect(($this->nights)())->toBe(['2027-01-10', '2027-01-11', '2027-01-13', '2027-01-14', '2027-01-15', '2027-01-16']);
    ($this->close)('2026-12-01', '2026-12-05')->assertSessionHasErrors('first');
    $other = User::factory()->create();
    app(Memberships::class)->join($other, Role::Host);
    $this->actingAs($other)->post("/host/stays/{$this->stay->id}/nights", ['first' => '2027-01-20', 'leave' => '2027-01-21', 'open' => false])->assertNotFound();
});

it('tells a guest which days are free, and lets one arrive when another leaves', function (): void {
    ($this->close)('2027-01-08', '2027-01-10');
    auth()->logout();
    $free = fn (string $arrive, string $leave): bool => (bool) $this->get("/stays/garden?arrive={$arrive}&leave={$leave}")->viewData('page')['props']['isFree'];
    expect($free('2027-01-10', '2027-01-12'))->toBeTrue()->and($free('2027-01-06', '2027-01-08'))->toBeTrue()->and($free('2027-01-09', '2027-01-11'))->toBeFalse();
    // Friday the 8th is taken, so the first free weekend is a week later.
    expect(app(Nights::class)->weekends($this->stay)[0])->toBe(['arrive' => '2027-01-15', 'leave' => '2027-01-17', 'nights' => 2, 'total' => 380]);
});

it('reads the calendar of another site, and gives ours without its nights', function (): void {
    Http::fake(['*' => Http::sequence()->push(($this->file)("DTSTART;VALUE=DATE:20270120\r\nDTEND;VALUE=DATE:20270123\r\nSUMMARY:Reserved for Tom", "DTSTART;VALUE=DATE:20270201\r\nDTEND;VALUE=DATE:20270202\r\nSTATUS:CANCELLED"))->push(($this->file)())->whenEmpty(Http::response('', 500))]);
    $this->actingAs($this->emily)->post("/host/stays/{$this->stay->id}/calendars", ['name' => 'Airbnb', 'url' => str_replace('https', 'webcal', $this->link)])->assertSessionHasNoErrors()->assertSessionHas('message', 'Airbnb is connected.');
    ($this->close)('2027-02-10', '2027-02-12');
    expect(($this->nights)())->toBe(['2027-01-20', '2027-01-21', '2027-01-22', '2027-02-10', '2027-02-11'])->and(DB::table('stay_calendars')->value('url'))->not->toContain('secret');
    $page = $this->get("/host/calendar?stay={$this->stay->id}")->assertOk();
    expect($page->getContent())->not->toContain('s=secret')->not->toContain('Tom');
    auth()->logout();
    $ours = $this->get('/stays/calendar/'.$this->stay->refresh()->calendar_key.'.ics')->assertOk()->getContent();
    expect(Ics::read((string) $ours))->toBe([['2027-02-10', '2027-02-12']]);

    // A booking was cancelled there: its nights are free here again.
    $calendar = Calendar::query()->sole();
    ReadCalendar::dispatchSync($calendar->id);
    expect(($this->nights)())->toBe(['2027-02-10', '2027-02-11']);
});

it('keeps the nights when the other site stops, and tells the owner once', function (): void {
    Http::fake(['*' => Http::sequence()->push(($this->file)("DTSTART;VALUE=DATE:20270120\r\nDTEND;VALUE=DATE:20270122"))->whenEmpty(Http::response('<html>', 200))]);
    $this->actingAs($this->emily)->post("/host/stays/{$this->stay->id}/calendars", ['name' => 'Stayz', 'url' => $this->link]);
    $id = Calendar::query()->sole()->id;
    ReadCalendar::dispatchSync($id);
    expect(DB::table('alerts')->count())->toBe(0);
    $this->travel(13)->hours();
    ReadCalendar::dispatchSync($id);
    ReadCalendar::dispatchSync($id);
    expect(($this->nights)())->toHaveCount(2)->and(DB::table('alerts')->pluck('title')->all())->toBe(['The Stayz calendar does not answer']);
    $this->delete("/host/stays/{$this->stay->id}/calendars/{$id}");
    expect(($this->nights)())->toBe([]);
});

it('refuses links that are not a calendar of another site', function (string $url): void {
    Http::preventStrayRequests();
    $this->actingAs($this->emily)->post("/host/stays/{$this->stay->id}/calendars", ['name' => 'Airbnb', 'url' => $url]);
    expect(Calendar::query()->whereNull('problem')->count())->toBe(0);
})->with(['http://www.airbnb.com/x.ics', 'not a link', 'https://127.0.0.1/x.ics', 'https://169.254.169.254/latest', 'https://localhost/x.ics']);

it('reads odd calendars', function (): void {
    expect(Ics::read(($this->file)("DTSTART:20270110T140000\r\nDTEND:20270112T100000")))->toBe([['2027-01-10', '2027-01-12']])
        ->and(Ics::read(($this->file)("DTSTART:20270110T140000Z\r\nDTEND:20270112T000000Z")))->toBe([['2027-01-11', '2027-01-12']])
        ->and(Ics::read(($this->file)("DTSTART;VALUE=DATE:20270\r\n 110")))->toBe([['2027-01-10', '2027-01-11']])
        ->and(Ics::read(($this->file)("DTSTART;VALUE=DATE:20270231\r\nDTEND;VALUE=DATE:20270301", "DTSTART;VALUE=DATE:20200101\r\nDTEND;VALUE=DATE:20200103")))->toBe([]);
    expect(fn () => Ics::read('<html>Sign in</html>'))->toThrow(InvalidArgumentException::class);
});

it('finds only homes that fit, with the whole price for the days', function (): void {
    $add = fn (array $more): Stay => Stay::query()->create([...['user_id' => $this->emily->id, 'slug' => Str::lower(Str::random(9)), 'status' => 'live', 'kind' => 'House', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'guests' => 4, 'bedrooms' => 2, 'features' => ['Wifi'], 'prices' => ['1' => 200], 'site_link' => 'https://www.garden.com.au', 'live_at' => now()], ...$more]);
    $this->stay->update(['status' => 'off']);
    $pool = $add(['title' => 'Pool', 'features' => ['Wifi', 'Pool'], 'prices' => ['1' => 400], 'cleaning' => 50]);
    $add(['title' => 'Cheap']);
    $add(['title' => 'Long', 'min_nights' => 3]);
    $add(['title' => 'Large', 'guests' => 10, 'bedrooms' => 5, 'kind' => 'Villa', 'prices' => ['1' => 900]]);
    $add(['title' => 'Draft', 'status' => 'draft']);
    $names = function (string $query): array {
        $names = array_column($this->get("/stays?{$query}")->assertOk()->viewData('page')['props']['stays'], 'name');
        sort($names);

        return $names;
    };
    auth()->logout();
    expect($names(''))->toBe(['Cheap', 'Large', 'Long', 'Pool'])->and($names('arrive=2027-02-01&leave=2027-02-03'))->toBe(['Cheap', 'Large', 'Pool'])->and($names('guests=8'))->toBe(['Large'])
        ->and($names('has[]=Pool'))->toBe(['Pool'])->and($names('kind=Villa'))->toBe(['Large'])->and($names('most=250'))->toBe(['Cheap', 'Long'])->and($names('rooms=3'))->toBe(['Large'])
        ->and($names('has[]=x&kind=Castle&most=abc&page=99&sort=;&place=../etc&guests[]=1'))->toBe(['Cheap', 'Large', 'Long', 'Pool']);
    Block::query()->create(['stay_id' => $pool->id, 'starts' => '2027-02-02', 'ends' => '2027-02-05']);
    expect($names('arrive=2027-02-01&leave=2027-02-03'))->toBe(['Cheap', 'Large'])->and($names('arrive=2027-02-05&leave=2027-02-07'))->toBe(['Cheap', 'Large', 'Pool']);
    $this->get('/stays?arrive=2027-02-05&leave=2027-02-07&sort=low')->assertInertia(fn ($page) => $page->where('stays.0.name', 'Cheap')->where('stays.1.total', 850)->where('count', 3));
    // Nothing of a stay is in the search for homes, and the page does not say where exactly it stands.
    expect($this->get('/stays')->getContent())->not->toContain('calendar_key')->not->toContain('site_link');
});
