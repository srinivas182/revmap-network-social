<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Tests;

use App\Models\User;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Boosts\Pass;
use App\Modules\Inspections\Booking;
use App\Modules\Inspections\Contracts\Viewing;
use App\Modules\Inspections\Hours;
use App\Modules\Listings\Contracts\IncomingListing;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\MakePhoto;
use App\Modules\Listings\Status;
use App\Modules\Listings\Visit;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use App\Platform\Support\CalendarFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    // Monday 1 February 2027, ten in the morning in Melbourne.
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Australia/Melbourne'));
    Mail::fake();
    app(Settings::class)->set('inspections.sign-in', false, 'test');
    Bus::fake([MakePhoto::class]);
    foreach (['inspections.on', 'leads.on', 'site.public', 'assistant.tools'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $this->as = function (User $user, Role $role, ?Agency $agency = null): User {
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    ($this->as)($this->owner, Role::Agency, $this->agency);
    $this->mia = ($this->as)(User::factory()->create(['name' => 'Mia Chen']), Role::Agent, $this->agency);
    $this->tom = ($this->as)(User::factory()->create(['name' => 'Tom Reed']), Role::Agent, $this->agency);
    $this->home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000]);
    $this->open = fn (string $at = '2027-02-06 10:00', ?Listing $home = null): Visit => Visit::query()->create(['listing_id' => ($home ?? $this->home)->id, 'starts_at' => $start = CarbonImmutable::parse($at, 'Australia/Melbourne')->utc(), 'ends_at' => $start->addMinutes(30)]);
    $this->book = function (array $with, ?Listing $home = null): TestResponse {
        $id = ($home ?? $this->home)->id;

        return $this->postJson("/book/{$id}", ['name' => 'Ben Buyer', 'email' => 'ben@example.test', 'phone' => '0400 000 000', 'people' => 2, 'agree' => true, 'agreement' => $this->getJson("/book/{$id}")->json('agreement'), ...$with]);
    };
    $this->sent = fn (string $to, string $subject): bool => Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($to) && str_contains($mail->letter->subject, $subject))->isNotEmpty();
    $this->hours = fn () => Hours::query()->create(['user_id' => $this->mia->id, 'is_on' => true, 'days' => [3 => ['09:00', '10:30']], 'minutes' => 30, 'notice_hours' => 24]);
    $this->crm = fn (array $visits, string $at) => app(ListingIntake::class)->receive(new IncomingListing($this->agency->id, 'E1', CarbonImmutable::parse($at), md5($at), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '9', 'street' => 'Hill Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000], visits: array_map(fn (array $one): array => array_map(fn (string $time): string => CarbonImmutable::parse($time, 'Australia/Melbourne')->utc()->toIso8601String(), $one), $visits), source: 'feed:1'));
});

it('books an open home once, with a calendar entry and a lead for the agent', function (): void {
    $visit = ($this->open)();
    ($this->book)(['visit' => $visit->id])->assertOk()->assertJson(['asked' => false]);
    ($this->book)(['visit' => $visit->id, 'people' => 3])->assertOk();
    $booking = Booking::query()->sole();
    expect($booking->only(['status', 'people', 'agent_id', 'agency_id']))->toBe(['status' => 'booked', 'people' => 3, 'agent_id' => $this->mia->id, 'agency_id' => $this->agency->id])
        ->and($booking->agreed)->toBe('Give my details to Mia Chen at Bay Realty, so they can run this visit and ask me about the home after it. Social Real Estate gives them to nobody else.');
    $mail = Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ben@example.test'))->sole();
    expect($mail->letter->lines[0])->toBe('Saturday 6 February, 10:00 am to 10:30 am')->and($mail->letter->calendar['text'])->toContain("UID:visit-{$booking->id}@", 'DTSTART:20270205T230000Z', 'METHOD:REQUEST');
    $lead = DB::table('leads')->sole();
    expect($lead->agent_id)->toBe($this->mia->id)->and($lead->answered_at)->not->toBeNull()->and(DB::table('lead_events')->value('kind'))->toBe('booked');
    // The link is a key. It goes to the inbox, never back to the page.
    expect(($this->book)(['visit' => $visit->id])->content())->not->toContain($booking->token);
});

it('asks for a yes, an email and a time that is still on', function (array $with, string $field): void {
    $visit = ($this->open)();
    ($this->book)(['visit' => $visit->id, ...$with])->assertJsonValidationErrors($field);
    expect(Booking::query()->count())->toBe(0);
})->with([[['agree' => false], 'agree'], [['email' => null], 'email'], [['visit' => 999999], 'visit'], [['visit' => null], 'visit'], [['name' => 'http://x.test'], 'name'], [['agreement' => 'Tell everyone'], 'agreement']]);

it('never books the time of another home, or a home that is not on the market', function (): void {
    $other = Listing::query()->create([...$this->home->only(['agency_id', 'agent_id', 'kind', 'suburb', 'state', 'postcode']), 'status' => 'active']);
    $visit = ($this->open)(home: $other);
    ($this->book)(['visit' => $visit->id])->assertJsonValidationErrors('visit');
    $this->home->update(['status' => 'sold']);
    $this->getJson("/book/{$this->home->id}")->assertNotFound();
    app(Features::class)->change('inspections.on', Audience::Off, 'test');
    $this->getJson("/book/{$other->id}")->assertNotFound();
});

it('follows the CRM: a moved time moves the booking, and a time that is gone cancels it', function (): void {
    ($this->crm)([['2027-02-06 10:00', '2027-02-06 10:30'], ['2027-02-13 10:00', '2027-02-13 10:30']], '2027-02-01 08:00');
    $home = Listing::query()->where('street', 'Hill Road')->sole();
    [$first, $second] = Visit::query()->where('listing_id', $home->id)->orderBy('starts_at')->get()->all();
    ($this->book)(['visit' => $first->id], $home)->assertOk();
    ($this->book)(['visit' => $second->id, 'email' => 'ann@example.test', 'phone' => null], $home)->assertOk();
    [$ben, $ann] = Booking::query()->orderBy('id')->get()->all();

    // The same file again changes nothing and writes to nobody.
    Mail::fake();
    ($this->crm)([['2027-02-06 10:00', '2027-02-06 10:30'], ['2027-02-13 10:00', '2027-02-13 10:30']], '2027-02-01 08:30');
    Mail::assertNothingQueued();

    ($this->crm)([['2027-02-06 11:15', '2027-02-06 11:45'], ['2027-02-20 09:00', '2027-02-20 09:30'], ['2027-02-27 09:00', '2027-02-27 09:30']], '2027-02-01 09:00');
    expect($ben->refresh()->starts_at->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'))->toBe('2027-02-06 11:15')->and($ben->sequence)->toBe(1)->and($ben->visit_id)->toBe($first->id)
        ->and($ann->refresh()->status)->toBe('cancelled')
        ->and(($this->sent)('ben@example.test', 'New time'))->toBeTrue()->and(($this->sent)('ann@example.test', 'Cancelled'))->toBeTrue();
    $entry = Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ann@example.test'))->sole()->letter->calendar;
    expect($entry['method'])->toBe('CANCEL')->and($entry['text'])->toContain('STATUS:CANCELLED', 'SEQUENCE:1');

    // The CRM owns these times, so nobody can make them differ here.
    $this->actingAs($this->owner)->put("/inspections/times/{$first->id}", ['day' => '2027-02-07', 'start' => '10:00', 'minutes' => 30])->assertSessionHasErrors('start');
    $this->delete("/inspections/times/{$first->id}")->assertSessionHasErrors('start');
});

it('cancels what is booked when a home leaves the market', function (): void {
    ($this->book)(['visit' => ($this->open)()->id])->assertOk();
    app(Listings::class)->save($this->home, ['status' => Status::Withdrawn], null);
    expect(Booking::query()->sole()->status)->toBe('cancelled')->and(($this->sent)('ben@example.test', 'Cancelled'))->toBeTrue();
});

it('adds, repeats, moves and takes away open times by hand', function (): void {
    $this->actingAs($this->mia)->post('/inspections/times', ['home' => $this->home->id, 'day' => '2027-03-27', 'start' => '10:00', 'minutes' => 30, 'weeks' => 3])->assertSessionHasNoErrors();
    // The clocks change on 4 April. It stays ten o'clock.
    expect(Visit::query()->orderBy('starts_at')->get()->map(fn (Visit $one): string => $one->starts_at->toIso8601String())->all())->toBe(['2027-03-26T23:00:00+00:00', '2027-04-02T23:00:00+00:00', '2027-04-10T00:00:00+00:00']);
    $this->post('/inspections/times', ['home' => $this->home->id, 'day' => '2027-03-27', 'start' => '10:15', 'minutes' => 30])->assertSessionHasErrors('start');
    $this->post('/inspections/times', ['home' => $this->home->id, 'day' => '2027-01-27', 'start' => '10:15', 'minutes' => 30])->assertSessionHasErrors('day');
    $visit = Visit::query()->orderBy('starts_at')->first();
    ($this->book)(['visit' => $visit->id]);
    $this->put("/inspections/times/{$visit->id}", ['day' => '2027-03-28', 'start' => '12:00', 'minutes' => 45])->assertSessionHasNoErrors();
    expect(Booking::query()->sole()->starts_at->equalTo($visit->refresh()->starts_at))->toBeTrue();
    $this->delete("/inspections/times/{$visit->id}")->assertSessionHasNoErrors();
    expect(Booking::query()->sole()->status)->toBe('cancelled');
    $this->actingAs($this->tom)->post('/inspections/times', ['home' => $this->home->id, 'day' => '2027-03-29', 'start' => '10:00', 'minutes' => 30])->assertNotFound();
});

it('offers only free hours for a private visit, and gives each to one person', function (): void {
    expect($this->getJson("/book/{$this->home->id}")->json('slots'))->toBe([]);
    ($this->hours)();
    ($this->open)('2027-02-03 09:30');
    $slots = $this->getJson("/book/{$this->home->id}")->json('slots');
    // Wednesday 9:00 and 10:00; 9:30 is an open home. And the Wednesday after.
    expect(array_map(fn (string $one): string => CarbonImmutable::parse($one)->setTimezone('Australia/Melbourne')->format('d H:i'), $slots))->toBe(['03 09:00', '03 10:00', '10 09:00', '10 09:30', '10 10:00']);
    ($this->book)(['at' => $slots[0]])->assertOk()->assertJson(['asked' => true]);
    ($this->book)(['at' => $slots[0], 'email' => 'ann@example.test'])->assertJsonValidationErrors('at');
    ($this->book)(['at' => '2027-02-03T03:00:00Z', 'email' => 'ann@example.test'])->assertJsonValidationErrors('at');

    $booking = Booking::query()->sole();
    expect($booking->status)->toBe('asked')->and(($this->sent)($this->mia->email, 'asks to see'))->toBeTrue()->and(DB::table('leads')->value('answered_at'))->toBeNull();
    $this->actingAs($this->tom)->post("/inspections/{$booking->id}/confirm")->assertNotFound();
    $this->actingAs($this->mia)->post("/inspections/{$booking->id}/confirm", ['day' => '2027-02-04', 'time' => '15:00'])->assertSessionHasNoErrors();
    expect($booking->refresh()->status)->toBe('booked')->and($booking->starts_at->setTimezone('Australia/Melbourne')->format('d H:i'))->toBe('04 15:00')->and(($this->sent)('ben@example.test', 'New time'))->toBeTrue();
});

it('shows a time by the clock of the home', function (): void {
    $perth = Listing::query()->create([...$this->home->only(['agency_id', 'agent_id', 'kind']), 'status' => 'active', 'street' => 'Swan Street', 'street_number' => '2', 'suburb' => 'Perth', 'state' => 'WA', 'postcode' => '6000']);
    $this->actingAs($this->mia)->post('/inspections/times', ['home' => $perth->id, 'day' => '2027-02-06', 'start' => '10:00', 'minutes' => 30])->assertSessionHasNoErrors();
    $visit = Visit::query()->sole();
    expect($visit->starts_at->toIso8601String())->toBe('2027-02-06T02:00:00+00:00');
    ($this->book)(['visit' => $visit->id], $perth);
    expect(Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ben@example.test'))->sole()->letter->lines[0])->toBe('Saturday 6 February, 10:00 am to 10:30 am');
});

it('lets a visitor change or cancel without an account', function (): void {
    ($this->hours)();
    [$first, $second] = [($this->open)(), ($this->open)('2027-02-13 10:00')];
    ($this->book)(['visit' => $first->id]);
    $booking = Booking::query()->sole();
    $this->get("/visit/{$booking->token}")->assertInertia(fn ($page) => $page->where('visit.status', 'booked')->has('choices.times', 1)->missing('visit.email'));
    $this->post("/visit/{$booking->token}/change", ['visit' => $second->id])->assertSessionHasNoErrors();
    expect($booking->refresh()->visit_id)->toBe($second->id)->and($booking->status)->toBe('booked');
    $this->post("/visit/{$booking->token}/change", ['at' => CarbonImmutable::parse('2027-02-10 09:00', 'Australia/Melbourne')->toIso8601String()])->assertSessionHasNoErrors();
    expect($booking->refresh()->status)->toBe('asked')->and($booking->is_private)->toBeTrue();
    $this->post("/visit/{$booking->token}/cancel")->assertSessionHasNoErrors();
    expect($booking->refresh()->status)->toBe('cancelled')->and(($this->sent)($this->mia->email, 'cancelled a visit'))->toBeTrue();
    $this->post("/visit/{$booking->token}/change", ['visit' => $second->id])->assertConflict();
    $this->get('/visit/'.str_repeat('a', 40))->assertNotFound();
});

it('checks people in by code, once, around the time only', function (): void {
    $visit = ($this->open)('2027-02-01 14:00');
    ($this->book)(['visit' => $visit->id]);
    $code = Str::afterLast((string) $this->actingAs($this->mia)->get("/inspections/open/{$visit->id}")->inertiaProps('visit.link'), '/');
    auth()->logout();
    $this->get("/in/{$code}")->assertInertia(fn ($page) => $page->where('home', null));
    $this->travelTo(CarbonImmutable::parse('2027-02-01 14:05', 'Australia/Melbourne'));
    $words = $this->get("/in/{$code}")->inertiaProps('agreement');
    $come = fn (array $with) => $this->postJson("/in/{$code}", ['name' => 'Ben Buyer', 'phone' => '0400000000', 'email' => null, 'agree' => true, 'agreement' => $words, 'key' => (string) Str::uuid(), ...$with]);
    // He booked with spaces in his number. It is the same person.
    $come([])->assertOk();
    $key = (string) Str::uuid();
    $come(['name' => 'Ann New', 'phone' => '0411 111 111', 'key' => $key])->assertOk();
    $come(['name' => 'Ann New', 'phone' => '0411 111 111', 'key' => $key])->assertOk();
    expect(session('url.intended'))->toContain('/property/');
    $come(['agree' => false])->assertJsonValidationErrors('agree');
    $come(['phone' => null])->assertJsonValidationErrors('email');
    expect(Booking::query()->count())->toBe(2)->and(Booking::query()->whereNotNull('came_at')->where('came_by', 'qr')->count())->toBe(2)->and(DB::table('lead_events')->where('kind', 'visited')->count())->toBe(2);
    expect(json_decode((string) DB::table('leads')->where('name', 'Ann New')->value('reasons')))->toContain('Came to see it');

    $this->travelTo(CarbonImmutable::parse('2027-02-01 17:00', 'Australia/Melbourne'));
    $come(['name' => 'Too Late', 'phone' => '0422 222 222'])->assertStatus(410);
    $this->actingAs($this->tom)->get("/inspections/open/{$visit->id}")->assertNotFound();
});

it('takes a visitor from a phone that was offline, once, at the right time', function (): void {
    $visit = ($this->open)('2027-02-01 14:00');
    $this->travelTo(CarbonImmutable::parse('2027-02-01 15:30', 'Australia/Melbourne'));
    $send = fn (array $with) => $this->actingAs($this->mia)->postJson("/inspections/open/{$visit->id}/visitors", ['key' => '6b0e8f3a-5a51-4a0f-9d3e-0f6f5f2f1a11', 'name' => 'Ann New', 'phone' => null, 'email' => 'ann@example.test', 'people' => 2, 'agreed' => false, 'at' => '2027-02-01T03:10:00Z', ...$with]);
    $send([])->assertOk();
    $send([])->assertOk();
    $booking = Booking::query()->sole();
    expect($booking->came_at->toIso8601String())->toBe('2027-02-01T03:10:00+00:00')->and($booking->agreed)->toBeNull()
        // No yes, so no lead and no thank-you email.
        ->and(DB::table('leads')->count())->toBe(0);
    $this->get('/inspections/follow-up')->assertInertia(fn ($page) => $page->where('groups.0.people.0.email', null)->where('groups.0.people.0.agreed', false));
    $this->post('/inspections/follow-up', ['ids' => [$booking->id], 'subject' => 'Hello', 'words' => 'Hello'])->assertSessionHasNoErrors();
    expect(($this->sent)('ann@example.test', 'Hello'))->toBeFalse()->and($booking->refresh()->thanked_at)->toBeNull();
    $send(['at' => '2027-02-05T03:10:00Z', 'key' => (string) Str::uuid()])->assertJsonValidationErrors('at');
});

it('reminds a visitor once, and asks the agent for the thank-you after the last home of the day', function (): void {
    [$visit, $later] = [($this->open)('2027-02-02 14:00'), ($this->open)('2027-02-02 15:00')];
    ($this->book)(['visit' => $visit->id]);
    Mail::fake();
    $at = function (string $time): void {
        $this->travelTo(CarbonImmutable::parse($time, 'Australia/Melbourne'));
        $this->artisan('inspections:rounds');
    };
    $at('2027-02-01 11:00');
    Mail::assertNothingQueued();
    $at('2027-02-01 17:00');
    $at('2027-02-01 18:00');
    Mail::assertQueued(LetterMail::class, 1);
    $this->travelTo(CarbonImmutable::parse('2027-02-02 14:03', 'Australia/Melbourne'));
    $this->actingAs($this->mia)->post('/inspections/'.Booking::query()->value('id').'/came')->assertSessionHasNoErrors();
    Mail::fake();
    $at('2027-02-02 14:45');
    Mail::assertNothingQueued();
    $at('2027-02-02 15:35');
    $at('2027-02-02 15:45');
    Mail::assertQueued(LetterMail::class, 1);
    expect(($this->sent)($this->mia->email, 'Thank 1 visitor today'))->toBeTrue();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('tasks', fn ($tasks): bool => collect($tasks)->contains('title', 'Thank 1 visitor')));
});

it('sends the thank-you that the agent approved, and saves what the buyer thinks', function (): void {
    $visit = ($this->open)('2027-02-01 14:00');
    ($this->open)('2027-02-06 10:00');
    ($this->book)(['visit' => $visit->id]);
    $booking = Booking::query()->sole();
    $this->travelTo(CarbonImmutable::parse('2027-02-01 15:00', 'Australia/Melbourne'));
    $this->actingAs($this->mia)->post("/inspections/{$booking->id}/came");
    $group = $this->get('/inspections/follow-up')->inertiaProps('groups.0');
    expect($group['words'])->toContain('1 Bay Road', 'Saturday 6 February');
    $this->actingAs($this->tom)->post('/inspections/follow-up', ['ids' => [$booking->id], 'subject' => 'Hi', 'words' => 'Hi']);
    expect($booking->refresh()->thanked_at)->toBeNull();
    $this->actingAs($this->mia)->post('/inspections/follow-up', ['ids' => [$booking->id], 'subject' => $group['subject'], 'words' => $group['words']]);
    $this->post('/inspections/follow-up', ['ids' => [$booking->id], 'subject' => $group['subject'], 'words' => $group['words']]);
    $thanks = Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ben@example.test') && str_starts_with($mail->letter->subject, 'Thank you'))->sole()->letter;
    expect($thanks->replyTo)->toBe($this->mia->email)->and($thanks->link)->toContain($booking->token);

    $this->post("/visit/{$booking->token}/feedback", ['like' => 'yes', 'price' => 'right', 'next' => ['contract'], 'words' => 'Lovely garden'])->assertSessionHasNoErrors();
    $lead = DB::table('leads')->sole();
    expect($booking->refresh()->feedback['like'])->toBe('yes')->and($lead->answered_at)->toBeNull()->and(json_decode($lead->reasons))->toContain('Likes it', 'Asked for the contract', 'Came to see it')->and(($this->sent)($this->mia->email, 'answered after the visit'))->toBeTrue();
    $this->get('/inspections')->assertInertia(fn ($page) => $page->where('month', ['came' => 1, 'said' => 1, 'likes' => 1])->where('toThank', 0));
});

it('gives each person a calendar of their own visits, and stops the old address', function (): void {
    ($this->hours)();
    $visit = ($this->open)();
    $buyer = User::factory()->create(['email' => 'ben@example.test']);
    $this->actingAs($buyer);
    ($this->book)(['visit' => $visit->id]);
    $mine = $this->get('/my-visits')->assertOk();
    $path = fn (string $link): string => (string) parse_url($link, PHP_URL_PATH);
    $link = $path($mine->inertiaProps('calendar.link'));
    expect($mine->inertiaProps('days.0.stops'))->toHaveCount(1);
    auth()->logout();
    $file = $this->get($link)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->content();
    expect($file)->toContain('SUMMARY:Visit: 1 Bay Road\\, Geelong VIC 3220', 'DTSTART:20270205T230000Z')->and(max(array_map(strlen(...), explode("\r\n", $file))))->toBeLessThanOrEqual(75);

    $agent = $path($this->actingAs($this->mia)->get('/inspections')->inertiaProps('calendar.link'));
    expect($this->get($agent)->content())->toContain("UID:open-{$visit->id}@")->not->toContain('Ben Buyer');
    // Another agent's calendar, and the calendar of someone who left, show nothing of it.
    expect($this->get($path($this->actingAs($this->tom)->get('/inspections')->inertiaProps('calendar.link')))->content())->not->toContain('BEGIN:VEVENT');
    app(People::class)->setStatus(Membership::query()->where('user_id', $this->mia->id)->sole(), 'ended');
    expect($this->get($agent)->content())->not->toContain('BEGIN:VEVENT');
    $owner = $path($this->actingAs($this->owner)->get('/inspections')->inertiaProps('calendar.link'));
    $this->post('/inspections/calendar');
    $this->get($owner)->assertNotFound();
});

it('keeps typed words from breaking a calendar file', function (): void {
    expect(CalendarFile::event('x', CarbonImmutable::now(), CarbonImmutable::now(), "A;B,C\\D\r\nBEGIN:VALARM", '', ''))->toContain('SUMMARY:A\\;B\\,C\\\\D\\nBEGIN:VALARM');
});

it('drafts a thank-you without any name', function (): void {
    $visit = ($this->open)('2027-02-01 11:00');
    ($this->book)(['visit' => $visit->id]);
    $id = Booking::query()->value('id');
    $this->travelTo(CarbonImmutable::parse('2027-02-01 12:00', 'Australia/Melbourne'));
    $this->actingAs($this->mia)->post("/inspections/{$id}/came");
    $this->mock(Writer::class, function ($writer): void {
        $writer->shouldReceive('isReady')->andReturnTrue();
        $writer->shouldReceive('write')->once()->withArgs(fn (string $rules, string $facts): bool => str_contains($facts, '1 Bay Road') && ! str_contains($facts, 'Ben') && ! str_contains($facts, '0400'))->andReturn(['text' => 'Thank you for coming.', 'in' => 1, 'out' => 1]);
    });
    $this->postJson('/inspections/follow-up/draft', ['id' => $id])->assertJson(['text' => 'Thank you for coming.', 'left' => 99]);
});

it('forgets visitors after two years, and keeps the numbers', function (): void {
    ($this->book)(['visit' => ($this->open)()->id]);
    $booking = Booking::query()->sole();
    $this->travel(25)->months();
    $this->artisan('inspections:forget');
    expect($booking->refresh()->only(['name', 'email', 'phone']))->toBe(['name' => 'Removed', 'email' => null, 'phone' => null]);
    $this->get("/visit/{$booking->token}")->assertNotFound();
});

it('shows a home by video, once the agent said yes', function (): void {
    app(Features::class)->change('module.meet', Audience::Everyone, 'test');
    ($this->hours)();
    $slot = $this->getJson("/book/{$this->home->id}")->assertJson(['video' => false])->json('slots.0');
    DB::table('meet_links')->insert(['user_id' => $this->mia->id, 'link' => 'https://meet.google.com/abc-defg-hij']);
    $this->getJson("/book/{$this->home->id}")->assertJson(['video' => true]);
    ($this->book)(['at' => $slot, 'video' => true])->assertOk()->assertJson(['asked' => true]);
    $booking = Booking::query()->sole();
    expect($booking->by_video)->toBeTrue()->and($booking->room())->toBeNull();
    $this->actingAs($this->mia)->post("/inspections/{$booking->id}/confirm")->assertSessionHasNoErrors();
    $room = $booking->refresh()->room();
    expect($room)->toContain('/meet/');
    $mail = Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ben@example.test') && str_contains($mail->letter->title, 'is booked'))->sole();
    expect(implode(' ', $mail->letter->lines))->toContain($room)->and($mail->letter->calendar['text'] ?? '')->toContain('LOCATION');
    // Nobody drives to a video visit.
    $this->get('/inspections')->assertInertia(fn ($page) => $page->where('days.0.google', null)->where('days.0.stops.0.video', $room));
    $this->post("/visit/{$booking->token}/cancel");
    expect($booking->refresh()->room())->toBeNull();
});

it('says what is wrong with the day or the time of an open home', function (): void {
    $post = fn (string $day, string $start) => $this->actingAs($this->mia)->post('/inspections/times', ['home' => $this->home->id, 'day' => $day, 'start' => $start, 'minutes' => 30]);
    $now = now('Australia/Melbourne');
    $post($now->subDay()->toDateString(), '10:00')->assertSessionHasErrors(['day' => 'This day is over. Choose today or a later day.']);
    $post($now->toDateString(), $now->subHour()->format('H:i'))->assertSessionHasErrors('start');
    $post($now->toDateString(), $now->addHour()->format('H:i'))->assertSessionHasNoErrors();
    $post($now->addYear()->toDateString(), '10:00')->assertSessionHasErrors('day');
});

it('checks a member in with one number, and tells nobody who it was', function (): void {
    $visit = ($this->open)('2027-02-01 14:00');
    $code = Str::afterLast((string) $this->actingAs($this->mia)->get("/inspections/open/{$visit->id}")->inertiaProps('visit.link'), '/');
    auth()->logout();
    $this->travelTo(CarbonImmutable::parse('2027-02-01 14:05', 'Australia/Melbourne'));
    $words = $this->get("/in/{$code}")->inertiaProps('agreement');
    $ben = User::factory()->create(['name' => 'Ben Member', 'phone' => '+61412345678', 'phone_verified_at' => now(), 'share_code' => 'ABCD2345']);
    $come = fn (string $member) => $this->postJson("/in/{$code}", ['member' => $member, 'agree' => true, 'agreement' => $words, 'key' => (string) Str::uuid()]);

    $come('ZZZZ 9999')->assertJsonValidationErrors('member');
    $come('abcd 2345')->assertOk()->assertExactJson(['ok' => true]);
    $come('0412 345 678')->assertOk();
    expect(Booking::query()->sole()->only(['name', 'came_by']))->toBe(['name' => 'Ben Member', 'came_by' => 'qr']);

    // A number that nobody proved belongs to nobody.
    $ben->forceFill(['phone_verified_at' => null])->save();
    $come('0412 345 678')->assertJsonValidationErrors('member');
});

it('says so when a visitor cancelled while the list was open', function (): void {
    $visit = ($this->open)('2027-02-01 14:00');
    ($this->book)(['visit' => $visit->id]);
    $booking = Booking::query()->sole();
    $booking->update(['status' => 'cancelled']);
    $this->actingAs($this->mia)->post("/inspections/{$booking->id}/came", [], ['X-Inertia' => 'true'])->assertSessionHas('message', "{$booking->name} cancelled this visit. The list is up to date now.");
});

it('writes to a visitor at the door, and once a week after it until they stop or the home is gone', function (): void {
    app(Features::class)->change('inspections.weekly', Audience::Everyone, 'test');
    $visit = ($this->open)('2027-02-01 14:00');
    $code = Str::afterLast((string) $this->actingAs($this->mia)->get("/inspections/open/{$visit->id}")->inertiaProps('visit.link'), '/');
    auth()->logout();
    $this->travelTo(CarbonImmutable::parse('2027-02-01 14:05', 'Australia/Melbourne'));
    $words = $this->get("/in/{$code}")->inertiaProps('agreement');
    $come = fn (string $name, string $email) => $this->postJson("/in/{$code}", ['name' => $name, 'phone' => null, 'email' => $email, 'agree' => true, 'agreement' => $words, 'key' => (string) Str::uuid()])->assertOk();
    $come('Ben Buyer', 'ben@example.test');
    $come('Nora No', 'nora@example.test');
    expect(($this->sent)('ben@example.test', 'You are checked in'))->toBeTrue()->and(($this->sent)($this->mia->email, 'Ben Buyer is at'))->toBeTrue()
        ->and(DB::table('alerts')->where('user_id', $this->mia->id)->where('title', 'like', 'Ben Buyer is at%')->count())->toBe(1);
    $ben = Booking::query()->where('email', 'ben@example.test')->sole();
    $this->post('/visit/'.Booking::query()->where('email', 'nora@example.test')->value('token').'/feedback', ['like' => 'no'])->assertSessionHasNoErrors();

    $round = function (string $time): int {
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse($time, 'Australia/Melbourne'));
        $this->artisan('inspections:rounds')->assertSuccessful();

        return Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => str_contains($mail->letter->subject, 'Still open'))->count();
    };
    expect($round('2027-02-05 10:00'))->toBe(0)
        // At night nobody gets one. In the morning Ben does, and Nora said that it is not for her.
        ->and($round('2027-02-08 22:00'))->toBe(0)->and($round('2027-02-09 10:00'))->toBe(1)->and($round('2027-02-09 10:05'))->toBe(0)->and($round('2027-02-16 10:30'))->toBe(1);
    $this->get("/visit/{$ben->token}")->assertInertia(fn ($page) => $page->where('visit.news', true));
    $this->post("/visit/{$ben->token}/news", ['on' => false])->assertSessionHasNoErrors();
    expect($round('2027-02-24 10:30'))->toBe(0);
    $this->post("/visit/{$ben->token}/news", ['on' => true]);
    $this->home->update(['status' => 'sold']);
    expect($round('2027-03-04 10:30'))->toBe(0);
    $this->get("/visit/{$ben->token}")->assertInertia(fn ($page) => $page->where('visit.news', null));
});

it('shows the times only to someone who signed in and pressed', function (): void {
    app(Settings::class)->set('inspections.sign-in', true, 'test');
    app(Features::class)->change('site.public', Audience::Everyone, 'test');
    $visit = ($this->open)();
    $page = "/property/1-bay-road-geelong-vic-3220-{$this->home->id}";
    $guest = $this->followingRedirects()->get($page)->assertInertia(fn ($page) => $page->has('page.visits', 0)->where('viewing.planned', 1)->where('viewing.hidden', true));
    expect($guest->content())->not->toContain($visit->starts_at->toIso8601String());
    $this->getJson("/book/{$this->home->id}")->assertExactJson(['members' => true]);
    $this->postJson("/book/{$this->home->id}", ['visit' => $visit->id, 'name' => 'Ben Buyer', 'email' => 'ben@example.test', 'agree' => true])->assertStatus(409);
    expect(Booking::query()->count())->toBe(0);

    $this->actingAs(User::factory()->create(['name' => 'Ann Archer', 'email' => 'ann@example.test']));
    $this->followingRedirects()->get($page)->assertInertia(fn ($page) => $page->has('page.visits', 0)->where('viewing.planned', 1));
    $this->getJson("/book/{$this->home->id}")->assertJsonPath('times.0.id', $visit->id);
    ($this->book)(['visit' => $visit->id])->assertOk();
    expect(Booking::query()->count())->toBe(1);
});

it('shows the days of a home that comes soon only to people with Early Access', function (): void {
    foreach (['early.on', 'site.public'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    app(Listings::class)->save($this->home->refresh(), ['status' => Status::ComingSoon], null);
    $buyer = User::factory()->create();
    $may = fn (?User $user): array => app(Viewing::class)->offers($user, $this->home->id);
    expect($may($buyer))->toBe(['open' => false, 'private' => false, 'hidden' => true, 'soon' => true]);
    $this->actingAs($buyer)->getJson("/book/{$this->home->id}")->assertNotFound();
    $this->followingRedirects()->get("/property/{$this->home->id}")->assertInertia(fn ($page) => $page->where('viewing.soon', true)->where('viewing.planned', 0)->where('page.visits', []));
    expect(DB::table('search_homes')->where('listing_id', $this->home->id)->value('next_visit'))->toBeNull();
    // A member sees them now, and everybody when it is on the market.
    Pass::query()->create(['user_id' => $buyer->id, 'ends_at' => now()->addMonth(), 'wants' => []]);
    expect($may($buyer)['soon'])->toBeFalse()->and($may($buyer)['open'])->toBeTrue();
    $this->getJson("/book/{$this->home->id}")->assertOk();
    app(Listings::class)->save($this->home->refresh(), ['status' => Status::Active], null);
    expect($may(User::factory()->create())['soon'])->toBeFalse();
});
