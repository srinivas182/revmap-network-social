<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Campaigns\Catalogue;
use App\Modules\Campaigns\Runs;
use App\Modules\Contacts\Contact;
use App\Modules\Inspections\Booking;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    // A Wednesday morning.
    $this->at = fn (string $time) => $this->travelTo(CarbonImmutable::parse($time, 'Australia/Melbourne'));
    ($this->at)('2027-06-02 10:05');
    Mail::fake();

    foreach (['module.contacts', 'module.campaigns', 'inspections.on', 'module.inspections'] as $one) {
        rescue(fn () => app(Features::class)->change($one, Audience::Everyone, 'test'), report: false);
    }

    app(Settings::class)->set('campaigns.advice', 'Our lawyer, 1 June 2027', 'test');
    $this->boss = User::factory()->create(['name' => 'Olivia Hart', 'email' => 'olivia@coast.test']);
    $this->agency = Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => $this->boss->id, 'abn' => '51824753556']);
    $join = function (User $user, Role $role): User {
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $this->agency, 'active')->id])->save();

        return $user;
    };
    $join($this->boss, Role::Agency);
    $this->noah = $join(User::factory()->create(['name' => 'Noah Reid', 'email' => 'noah@coast.test']), Role::Agent);
    $this->person = fn (string $name, array $with = []): Contact => Contact::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->noah->id, 'name' => "{$name} Test", 'email' => Str::lower($name).'@example.test', 'state' => 'VIC', 'suburb' => 'Geelong', 'agree' => 'client', ...$with]);
    $this->on = fn (string ...$keys) => $this->actingAs($this->boss)->put('/campaigns/switch', ['campaigns' => $keys, 'on' => true])->assertSessionHasNoErrors();
    $this->mails = fn (string $to): array => Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($to))->map(fn (LetterMail $mail): string => $mail->letter->subject)->values()->all();
    $this->go = fn () => $this->artisan('campaigns:send')->assertSuccessful();
    $this->home = fn (array $with = []): Listing => Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->noah->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'published_at' => now()->subDays(9), ...$with]);
});

it('wishes a happy birthday once, in the name of their own agent', function (): void {
    ($this->person)('Ava', ['birthday' => '0602']);
    ($this->person)('Tomorrow', ['birthday' => '0603']);
    ($this->person)('Unsure', ['birthday' => '0602', 'agree' => 'ask']);
    ($this->person)('No', ['birthday' => '0602', 'agree' => 'no']);
    ($this->go)();
    Mail::assertNothingQueued();
    ($this->on)('birthday');
    ($this->go)();
    ($this->go)();
    Mail::assertQueuedCount(1);
    $mail = Mail::queued(LetterMail::class)->sole();
    expect($mail->letter->subject)->toBe('Happy birthday, Ava')->and($mail->letter->replyTo)->toBe('noah@coast.test')->and($mail->envelope()->from->name)->toBe('Noah at Coast Realty')->and($mail->headers()->text)->toHaveKeys(['List-Unsubscribe', 'List-Unsubscribe-Post']);
    $html = $mail->render();
    expect($html)->toContain('Sent by Coast Realty, ABN 51 824 753 556', 'Stop these emails', 'Noah Reid')->not->toContain('{agency}');
    ($this->at)('2028-06-02 10:05');
    ($this->go)();
    Mail::assertQueuedCount(2);
});

it('writes on the right day', function (string $campaign, array $with, string $day, ?string $subject): void {
    ($this->at)("{$day} 10:05");
    ($this->person)('Ava', $with);
    ($this->on)($campaign);
    ($this->go)();
    expect(($this->mails)('ava@example.test'))->toBe($subject === null ? [] : [$subject]);
})->with([
    'bought yesterday' => ['bought', ['bought_on' => '2027-06-01'], '2027-06-02', 'Welcome home, Ava'], 'bought long ago' => ['bought', ['bought_on' => '2024-06-01'], '2027-06-02', null],
    'sold yesterday' => ['sold', ['sold_on' => '2027-06-01'], '2027-06-02', 'Thank you, Ava'], 'review' => ['review', ['sold_on' => '2027-05-19'], '2027-06-02', 'A small favour, Ava?'],
    'a month' => ['new-home', ['bought_on' => '2027-05-03'], '2027-06-02', 'How is the new home, Ava?'], 'three years' => ['anniversary', ['bought_on' => '2024-06-02'], '2027-06-02', 'Happy home anniversary, Ava'], 'the day itself' => ['anniversary', ['bought_on' => '2027-06-02'], '2027-06-02', null],
    'price update' => ['price-update', ['bought_on' => '2025-12-02'], '2027-06-02', 'What is happening in Geelong, Ava'], 'price update too soon' => ['price-update', ['bought_on' => '2026-12-02'], '2027-06-02', null], 'quiet' => ['quiet', ['last_on' => '2026-12-04'], '2027-06-02', 'How are you, Ava?'],
    'after the appraisal' => ['appraisal', ['appraised_on' => '2027-05-26'], '2027-06-02', 'Your appraisal, Ava'], 'appraised and sold' => ['appraisal', ['appraised_on' => '2027-05-26', 'sold_on' => '2027-05-28'], '2027-06-02', null],
    'christmas eve' => ['season', [], '2027-12-24', 'Merry Christmas, Ava'], 'easter 2027' => ['season', [], '2027-03-28', 'Happy Easter, Ava'], 'easter 2028' => ['season', [], '2028-04-16', 'Happy Easter, Ava'], 'no season' => ['season', [], '2027-06-02', null],
    'leap year child' => ['birthday', ['birthday' => '0229'], '2027-02-28', 'Happy birthday, Ava'],
]);

it('waits until nine by the clock of the person', function (): void {
    ($this->person)('Perth', ['birthday' => '0602', 'state' => 'WA']);
    ($this->on)('birthday');
    ($this->go)();
    expect(($this->mails)('perth@example.test'))->toBe([]);
    ($this->at)('2027-06-02 11:05');
    ($this->go)();
    expect(($this->mails)('perth@example.test'))->toHaveCount(1);
});

it('sends no more than one a day and three a week, but always the first ones', function (): void {
    // A birthday, a year in the home, and six months without a word: all today.
    ($this->person)('Ava', ['birthday' => '0602', 'bought_on' => '2026-06-02', 'last_on' => '2026-12-04']);
    ($this->on)('birthday', 'anniversary', 'quiet');
    ($this->go)();
    expect(($this->mails)('ava@example.test'))->toBe(['Happy birthday, Ava']);
});

it('shows buyers the new homes that fit, sellers their numbers, and owners what sold near them', function (): void {
    $home = ($this->home)(['published_at' => now()->subDay()]);
    ($this->person)('Fits', ['tags' => ['Buyer'], 'wish' => ['suburbs' => ['geelong'], 'most' => 700000, 'beds' => null]]);
    ($this->person)('Poor', ['tags' => ['Buyer'], 'wish' => ['suburbs' => ['Geelong'], 'most' => 300000, 'beds' => null]]);
    ($this->person)('Seller', ['listing_id' => $home->id]);
    $sold = ($this->home)(['street_number' => '7', 'status' => 'sold', 'sold_on' => '2027-06-02']);
    ($this->person)('Owner', ['tags' => ['Owner']]);
    $this->artisan('search:rebuild');
    ($this->on)('fit', 'live', 'week', 'near');
    ($this->go)();
    expect(($this->mails)('seller@example.test'))->toBe(['Your home is live, Seller']);
    ($this->at)('2027-06-03 10:05');
    ($this->go)();
    expect(($this->mails)('fits@example.test'))->toBe(['New homes for you, Fits'])->and(($this->mails)('poor@example.test'))->toBe([])->and(($this->mails)('owner@example.test'))->toBe(['Sold in Geelong']);
    $mail = Mail::queued(LetterMail::class, fn (LetterMail $one): bool => $one->hasTo('fits@example.test'))->sole();
    expect($mail->letter->items)->toHaveCount(1)->and($mail->letter->items[0]['link'])->toContain('/property/');
    ($this->at)('2027-06-07 10:05');
    ($this->go)();
    expect(($this->mails)('seller@example.test'))->toBe(['Your home is live, Seller', 'Your week in numbers, Seller']);
    expect($sold->id)->not->toBe($home->id);
});

it('thanks who came to a home, and tells them a lower price', function (): void {
    $home = ($this->home)();
    $came = fn (string $name, string $at): Booking => Booking::query()->create(['token' => Str::random(40), 'listing_id' => $home->id, 'agency_id' => $this->agency->id, 'agent_id' => $this->noah->id, 'name' => $name, 'email' => Str::lower($name).'@example.test', 'agreed' => 'Yes', 'starts_at' => $start = CarbonImmutable::parse($at, 'Australia/Melbourne')->utc(), 'ends_at' => $start->addMinutes(30), 'status' => 'booked', 'came_at' => $start]);
    $ben = $came('Ben', '2027-06-01 11:00');
    ($this->on)('visit', 'price');
    ($this->go)();
    expect(($this->mails)('ben@example.test'))->toHaveCount(1)->and($ben->fresh()->thanked_at)->not->toBeNull();
    $link = Mail::queued(LetterMail::class)->sole()->letter->link;
    $this->get((string) parse_url((string) $link, PHP_URL_PATH))->assertRedirect($ben->link().'#after');
    ($this->at)('2027-06-04 09:30');
    $home->update(['price' => 600000]);
    DB::table('listing_events')->where('listing_id', $home->id)->delete();
    DB::table('listing_events')->insert(['listing_id' => $home->id, 'source' => 'hand', 'kind' => 'changed', 'changes' => json_encode(['price' => [640000, 600000]]), 'created_at' => now()]);
    $came('Late', '2027-06-04 10:00');
    ($this->at)('2027-06-04 11:05');
    ($this->go)();
    expect(($this->mails)('ben@example.test')[1])->toContain('New price for')->and(($this->mails)('late@example.test'))->toBe([]);
});

it('stops at once for the whole agency, and stays stopped after the next file', function (): void {
    $ava = ($this->person)('Ava', ['birthday' => '0602', 'last_on' => '2026-12-05']);
    ($this->on)('birthday', 'quiet');
    ($this->go)();
    $token = DB::table('campaign_sends')->value('token');
    $this->app['auth']->forgetGuards();
    $this->get("/campaigns/seen/{$token}.gif")->assertOk()->assertHeader('Content-Type', 'image/gif');
    $this->get("/campaigns/stop/{$token}")->assertInertia(fn ($page) => $page->component('campaigns/stop')->where('isDone', false)->where('company', 'Coast Realty'));
    expect(DB::table('campaign_stops')->count())->toBe(0);
    // The button of the mailbox itself.
    $this->post("/campaigns/stop/{$token}", ['List-Unsubscribe' => 'One-Click'])->assertOk();
    $this->get("/campaigns/stop/{$token}")->assertInertia(fn ($page) => $page->where('isDone', true));
    $ava->update(['agree' => 'yes']);
    ($this->at)('2027-06-03 10:05');
    ($this->go)();
    expect(($this->mails)('ava@example.test'))->toHaveCount(1)->and(DB::table('campaign_sends')->value('opened_at'))->not->toBeNull();
    $this->get('/campaigns/stop/'.str_repeat('a', 40))->assertNotFound();
});

it('lets an agent run their own, and shows what the agency runs', function (): void {
    ($this->person)('Mine', ['birthday' => '0602']);
    ($this->person)('Other', ['birthday' => '0602', 'agent_id' => $this->boss->id]);
    ($this->on)('review');
    $this->actingAs($this->noah)->put('/campaigns/switch', ['campaigns' => ['birthday'], 'on' => true]);
    $this->put('/campaigns/birthday/own', ['own' => 'Come by for a coffee.']);
    $this->put('/campaigns/birthday/own', ['own' => 'See https://bad.test'])->assertSessionHasErrors('own');
    $this->put('/campaigns/names', ['name' => 'Noah, Coast', 'reply' => 'hello@coast.test'])->assertSessionHasNoErrors();
    $this->get('/campaigns')->assertInertia(fn ($page) => $page->component('campaigns/index')->has('groups', 4)->where('isAgency', false)->where('problem', null)->where('from.name', 'Noah, Coast')->where('groups.0.mails.0.on', true)->where('groups.0.mails.0.people', 1));
    ($this->go)();
    Mail::assertQueuedCount(1);
    $mail = Mail::queued(LetterMail::class)->sole();
    expect($mail->hasTo('mine@example.test'))->toBeTrue()->and($mail->render())->toContain('Come by for a coffee.')->and($mail->letter->replyTo)->toBe('hello@coast.test');
});

it('sends nobody the same email twice when the agency and the agent both have it on', function (): void {
    ($this->person)('Ava', ['birthday' => '0602']);
    ($this->on)('birthday');
    $this->actingAs($this->noah)->put('/campaigns/switch', ['campaigns' => ['birthday'], 'on' => true]);
    ($this->go)();
    Mail::assertQueuedCount(1);
});

it('sends a test to yourself with a made-up person', function (): void {
    $this->actingAs($this->noah)->postJson('/campaigns/near/test')->assertOk()->assertJson(['text' => 'Sent to noah@coast.test.']);
    expect(($this->mails)('noah@coast.test'))->toBe(['Sold in Geelong'])->and(DB::table('campaign_sends')->count())->toBe(0);
});

it('stays shut until the words are approved and the agency has an ABN', function (): void {
    ($this->person)('Ava', ['birthday' => '0602']);
    ($this->on)('birthday');
    app(Settings::class)->set('campaigns.advice', '', 'test');
    $this->putJson('/campaigns/switch', ['campaigns' => ['review'], 'on' => true])->assertJsonValidationErrors(['on' => 'Campaigns open when SRE has approved the words.']);
    ($this->go)();
    app(Settings::class)->set('campaigns.advice', 'Yes', 'test');
    $this->agency->update(['abn' => null]);
    $this->putJson('/campaigns/switch', ['campaigns' => ['review'], 'on' => true])->assertJsonValidationErrors(['on' => 'Add the ABN']);
    ($this->go)();
    Mail::assertNothingQueued();
    // Off always works.
    $this->put('/campaigns/switch', ['campaigns' => ['birthday'], 'on' => false])->assertSessionHasNoErrors();
    expect(Runs::query()->sole()->is_on)->toBeFalse();
});

it('gives a buyers agent the group that fits, and a buyer none', function (): void {
    $lena = User::factory()->create();
    $lena->forceFill(['last_role' => (string) app(People::class)->add($lena, Role::BuyersAgent, null, 'active')->id])->save();
    $this->actingAs($lena)->get('/campaigns')->assertInertia(fn ($page) => $page->has('groups', 1)->where('groups.0.key', 'stay'));
    $this->put('/campaigns/switch', ['campaigns' => ['near'], 'on' => true])->assertSessionHasErrors('campaigns.0');
    $buyer = User::factory()->create();
    app(Memberships::class)->join($buyer, Role::Buyer);
    $this->actingAs($buyer)->get('/campaigns')->assertNotFound();
});

it('leaves no mark in the words of any campaign', function (): void {
    foreach (Catalogue::all() as $key => $one) {
        $this->actingAs($this->noah)->postJson("/campaigns/{$key}/test")->assertOk();
        $mail = Mail::queued(LetterMail::class)->last();
        expect($mail->render())->not->toMatch('/\{[a-z]+\}/')->and($mail->letter->subject)->not->toContain('{', '  ')->and($one->name)->not->toBe('');
        $this->travel(2)->minutes();
    }
});
