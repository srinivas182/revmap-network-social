<?php

declare(strict_types=1);

namespace App\Modules\Leads\Tests;

use App\Models\User;
use App\Modules\Adverts\Advert;
use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Leads\AskTypes;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Leads\OnListingChanged;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 00:30', 'UTC'));
    Mail::fake();
    foreach (['leads.on', 'site.public', 'assistant.tools', 'billing.on'] as $switch) {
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
    $this->home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'beds' => 3, 'baths' => 1]);
    $this->ask = function (array $with = [], string $kind = 'home', ?int $id = null) {
        $id ??= $this->home->id;

        return $this->postJson("/ask/{$kind}/{$id}", ['name' => 'Ben Buyer', 'email' => 'ben@example.test', 'phone' => '0400 000 000', 'message' => 'Is the shed included?', 'wants' => ['question'], 'agree' => true, 'agreement' => $this->getJson("/ask/{$kind}/{$id}")->json('agreement'), ...$with]);
    };
    $this->lead = function (): Lead {
        ($this->ask)()->assertOk();

        return Lead::query()->latest('id')->firstOrFail();
    };
    $this->stage = fn (Lead $lead, string $name): int => Board::stages($lead->board)->firstWhere('name', $name)->id;
});

it('sends a question to the agent of the home and nobody else', function (): void {
    ($this->ask)()->assertOk()->assertJson(['to' => 'Mia Chen at Bay Realty']);
    $lead = Lead::query()->sole();
    expect($lead->only(['board', 'agent_id', 'about', 'agreed', 'email']))->toBe(['board' => "a:{$this->agency->id}", 'agent_id' => $this->mia->id, 'about' => '1 Bay Road, Geelong VIC 3220', 'agreed' => 'Send my details to Mia Chen at Bay Realty, so they can answer me. Social Real Estate gives them to nobody else.', 'email' => 'ben@example.test']);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->mia->email) && $mail->letter->replyTo === 'ben@example.test' && in_array('Is the shed included?', $mail->letter->lines, true));
    // What they wrote is not sent on to the address they typed.
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ben@example.test') && ! str_contains(implode(' ', $mail->letter->lines), 'shed'));
    Mail::assertQueued(LetterMail::class, 2);
    expect(json_encode(DB::table('event_log')->where('name', 'lead.came')->value('payload')))->not->toContain('ben');

    $this->actingAs($this->mia)->get("/leads/{$lead->id}")->assertInertia(fn ($page) => $page->where('lead.phone', '0400 000 000')->where('lead.waiting', true));
    $this->actingAs($this->tom)->get("/leads/{$lead->id}")->assertNotFound();
    $this->actingAs($this->owner)->get("/leads/{$lead->id}")->assertOk();
    $this->actingAs(User::factory()->create())->get('/leads')->assertNotFound();
    $other = User::factory()->create();
    ($this->as)($other, Role::Agency, Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => $other->id]));
    $this->actingAs($other)->get("/leads/{$lead->id}")->assertNotFound();
    $this->put("/leads/{$lead->id}/stage", ['stage' => $lead->stage_id])->assertNotFound();
});

it('needs a yes, a way to answer, and a real question', function (array $with, string $field): void {
    ($this->ask)($with)->assertJsonValidationErrors($field);
    expect(Lead::query()->count())->toBe(0);
})->with([[['agree' => false], 'agree'], [['email' => null, 'phone' => null], 'email'], [['message' => ''], 'message'], [['wants' => [], 'message' => null], 'message'], [['agreement' => 'Share it with everyone'], 'agreement'], [['phone' => 'call me'], 'phone']]);

it('keeps one lead for one person, and ignores programs', function (): void {
    ($this->ask)(['company_url' => 'x'])->assertOk();
    expect(Lead::query()->count())->toBe(0);
    $lead = ($this->lead)();
    $lead->answered();
    ($this->ask)(['message' => 'Can I see it?', 'wants' => ['visit']])->assertOk();
    expect(Lead::query()->count())->toBe(1)->and($lead->refresh()->answered_at)->toBeNull()->and($lead->wants)->toBe(['question', 'visit'])->and($lead->reasons)->toContain('Asked 2 times', 'Wants to see it');
    $this->home->update(['status' => 'withdrawn']);
    $this->getJson("/ask/home/{$this->home->id}")->assertNotFound();
    app(Features::class)->change('leads.on', Audience::Off, 'test');
    $this->getJson("/ask/agent/{$this->mia->id}")->assertNotFound();
});

it('says who to call first, and why', function (): void {
    $member = User::factory()->create(['email' => 'ben@example.test']);
    $folder = DB::table('saved_folders')->insertGetId(['user_id' => $member->id, 'name' => 'Homes', 'token' => str_repeat('a', 32), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('saved_homes')->insert(['folder_id' => $folder, 'listing_id' => $this->home->id, 'created_at' => now()]);
    $this->actingAs($member);
    ($this->ask)(['wants' => ['visit', 'contract'], 'message' => 'My loan is pre-approved.'])->assertOk();
    $lead = Lead::query()->sole();
    expect($lead->heat())->toBe('hot')->and($lead->reasons)->toBe(['Gave a phone number', 'Is a member here', 'Saved this home', 'Wants to see it', 'Asked for the contract', 'Says the loan is approved']);
});

it('moves a lead to sold with its price, and back', function (): void {
    $lead = ($this->lead)();
    $this->actingAs($this->mia)->put("/leads/{$lead->id}/stage", ['stage' => ($this->stage)($lead, 'Offer')])->assertSessionHasNoErrors();
    expect($lead->refresh()->answered_at)->not->toBeNull()->and($lead->ended_at)->toBeNull();
    $this->put("/leads/{$lead->id}/stage", ['stage' => ($this->stage)($lead, 'Sold'), 'value' => 655000]);
    expect($lead->refresh()->value)->toBe(655000)->and($lead->ended_at)->not->toBeNull();
    $this->get('/enquiries')->assertInertia(fn ($page) => $page->where('numbers.won', 1)->where('numbers.value', 655000)->where('mayChange', false));
    $this->put("/leads/{$lead->id}/stage", ['stage' => ($this->stage)($lead, 'New')]);
    expect($lead->refresh()->only(['value', 'ended_at']))->toBe(['value' => null, 'ended_at' => null]);
    $foreign = Board::stages('u:999:home')->first();
    $this->put("/leads/{$lead->id}/stage", ['stage' => $foreign->id])->assertSessionHasErrors('stage');
});

it('reminds the agent after 20 minutes, once', function (): void {
    $lead = ($this->lead)();
    $count = fn (): int => DB::table('alerts')->where('user_id', $lead->agent_id)->where('title', 'like', '%waits for%')->count();
    $this->travel(10)->minutes();
    $this->artisan('leads:rounds');
    expect($count())->toBe(0);
    $this->travel(12)->minutes();
    $this->artisan('leads:rounds');
    $this->artisan('leads:rounds');
    expect($count())->toBe(1);
});

it('gives an inspection a day, and makes it a visit', function (): void {
    app(Features::class)->change('inspections.on', Audience::Everyone, 'test');
    $lead = ($this->lead)();
    $stage = ($this->stage)($lead, 'Inspection');
    $this->actingAs($this->mia)->put("/leads/{$lead->id}/stage", ['stage' => $stage, 'at' => '2027-01-30T10:00'])->assertSessionHasErrors('at');
    $this->put("/leads/{$lead->id}/stage", ['stage' => $stage, 'at' => '2027-02-03T10:00'])->assertSessionHasNoErrors();
    $visit = DB::table('bookings')->where('lead_id', $lead->id)->sole();
    expect(CarbonImmutable::parse($visit->starts_at)->equalTo(CarbonImmutable::parse('2027-02-03 10:00', 'Australia/Melbourne')))->toBeTrue()->and($visit->status)->toBe('booked')->and($lead->refresh()->stage_id)->toBe($stage);
    $this->travelTo(CarbonImmutable::parse('2027-02-05 01:00', 'UTC'));
    expect($this->get('/inspections/past?find='.urlencode(explode(' ', $lead->name)[0]))->assertOk()->inertiaProps('found'))->toBe(1);
    expect($this->get('/inspections/past?result=came')->inertiaProps('found'))->toBe(0);
    expect($this->get('/inspections/past?kind=private')->inertiaProps('found') + $this->get('/inspections/past?kind=open')->inertiaProps('found'))->toBe(1);
});

it('lets the agency make its own stages, and loses nobody', function (): void {
    $lead = ($this->lead)();
    $lead->update(['stage_id' => ($this->stage)($lead, 'Inspection')]);
    $rows = fn () => Board::stages($lead->board)->map(fn ($one): array => $one->only(['id', 'name', 'kind']))->all();
    $this->actingAs($this->mia)->put('/leads/stages', ['stages' => $rows()])->assertForbidden();
    $this->actingAs($this->owner)->put('/leads/stages', ['stages' => array_values(array_filter($rows(), fn (array $one): bool => $one['kind'] !== 'won'))])->assertSessionHasErrors('stages');
    $next = array_values(array_filter($rows(), fn (array $one): bool => $one['name'] !== 'Inspection'));
    $next[0]['name'] = 'Just came';
    array_splice($next, 1, 0, [['id' => null, 'name' => 'Waiting for the bank', 'kind' => 'open']]);
    $this->put('/leads/stages', ['stages' => $next])->assertSessionHasNoErrors();
    expect(Board::stages($lead->board)->pluck('name')->all())->toBe(['Just came', 'Waiting for the bank', 'Contacted', 'Offer', 'Sold', 'Not going ahead'])->and($lead->refresh()->stage->name)->toBe('Just came');
});

it('writes back, takes notes and reminds', function (): void {
    $lead = ($this->lead)();
    Mail::fake();
    $this->actingAs($this->mia)->post("/leads/{$lead->id}/email", ['subject' => 'The shed', 'words' => "Yes, it stays.\n\nCome on Saturday."])->assertSessionHasNoErrors();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ben@example.test') && $mail->letter->replyTo === $this->mia->email && $mail->letter->lines === ['Yes, it stays.', 'Come on Saturday.']);
    expect($lead->refresh()->answered_at)->not->toBeNull();
    $this->put("/leads/{$lead->id}/reminder", ['at' => '2027-02-02T09:00', 'of' => 'Ask about the loan'])->assertSessionHasNoErrors();
    expect($lead->refresh()->remind_at->toIso8601String())->toBe('2027-02-01T22:00:00+00:00');
    $this->travelTo(CarbonImmutable::parse('2027-02-01 22:01', 'UTC'));
    $this->artisan('leads:rounds');
    $this->artisan('leads:rounds');
    Mail::assertQueued(LetterMail::class, 2);
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('kpis.0.label', 'Waiting for you'));
});

it('puts the late ones first, and tells the agent once', function (): void {
    ($this->lead)();
    Mail::fake();
    $this->artisan('leads:rounds');
    Mail::assertNothingQueued();
    $this->travel(5)->hours();
    $this->artisan('leads:rounds');
    $this->artisan('leads:rounds');
    Mail::assertQueued(LetterMail::class, 1);
    $this->actingAs($this->mia)->get('/dashboard')->assertInertia(fn ($page) => $page->where('tasks.0.title', 'Call Ben Buyer')->where('tasks.0.tone', 'bad')->where('kpis.0.note', '1 late'));
    $this->get('/enquiries?show=late')->assertInertia(fn ($page) => $page->where('numbers.late', 1)->where('leads.0.late', true));
});

it('gives a lead to a colleague', function (): void {
    $lead = ($this->lead)();
    $this->actingAs($this->mia)->put("/leads/{$lead->id}/agent", ['agent' => $this->tom->id])->assertForbidden();
    $this->actingAs($this->owner)->put("/leads/{$lead->id}/agent", ['agent' => $this->tom->id])->assertSessionHasNoErrors();
    $this->put("/leads/{$lead->id}/agent", ['agent' => User::factory()->create()->id])->assertSessionHasErrors('agent');
    $this->actingAs($this->tom)->get("/leads/{$lead->id}")->assertOk();
    $this->actingAs($this->mia)->get("/leads/{$lead->id}")->assertNotFound();
});

it('drafts an answer without sending who they are to the AI', function (): void {
    ($this->ask)(['message' => 'Call me on 0400 111 222 or ben@example.test. Is the shed included?'])->assertOk();
    $lead = Lead::query()->sole();
    $this->mock(Writer::class, function ($writer): void {
        $writer->shouldReceive('isReady')->andReturnTrue();
        $writer->shouldReceive('write')->once()->withArgs(fn (string $rules, string $facts): bool => str_contains($facts, 'shed') && str_contains($facts, '640,000') && ! str_contains($facts, 'Ben') && ! str_contains($facts, '0400') && ! str_contains($facts, '@'))->andReturn(['text' => 'I will check the shed for you.', 'in' => 1, 'out' => 1]);
    });
    $this->actingAs($this->mia)->postJson("/leads/{$lead->id}/ai", ['how' => 'reply'])->assertJson(['text' => 'I will check the shed for you.', 'left' => 99]);
});

it('gives an advert lead to one business, and shows what came back', function (): void {
    $shop = ($this->as)(User::factory()->create(), Role::Advertiser);
    $rival = ($this->as)(User::factory()->create(), Role::Advertiser);
    $make = fn (User $user): Advert => Advert::query()->create(['user_id' => $user->id, 'spot' => 1, 'postcode' => '3220', 'category' => 'Moving', 'business' => 'Bay Movers', 'title' => 'Moving made easy', 'website' => 'https://example.com', 'status' => 'live', 'starts_on' => '2027-01-23', 'ends_on' => '2027-02-21', 'paid' => 9000]);
    [$mine] = [$make($shop), $make($rival)];
    expect(app(AdvertSpots::class)->forPage('3220')[1])->toMatchArray(['quote' => true, 'website' => true]);
    ($this->ask)(['wants' => [], 'message' => 'Two bedrooms on Friday'], 'advert', $mine->id)->assertJson(['to' => 'Bay Movers']);
    ($this->ask)(['wants' => [], 'message' => 'A piano', 'email' => 'ann@example.test', 'phone' => null], 'advert', $mine->id);
    $lead = Lead::query()->orderBy('id')->firstOrFail();
    Mail::assertNotQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($rival->email));
    $this->actingAs($rival)->get("/leads/{$lead->id}")->assertNotFound();
    $this->get('/leads')->assertInertia(fn ($page) => $page->has('leads', 0));
    $this->actingAs($shop)->put("/leads/{$lead->id}/stage", ['stage' => ($this->stage)($lead, 'Won'), 'value' => 450]);
    // 10 of 30 days have passed, so a third of the money is spent.
    $this->get('/my-adverts')->assertInertia(fn ($page) => $page->where('results.total', ['paid' => 9000, 'used' => 3000, 'leads' => 2, 'won' => 1, 'value' => 450, 'answered' => 1]));
    $this->put("/my-adverts/{$mine->id}/quote", ['only' => true]);
    expect($mine->refresh()->quote_only)->toBeTrue();
    $this->actingAs($rival)->put("/my-adverts/{$mine->id}/quote", ['only' => false])->assertNotFound();
});

it('forgets people after two years, and keeps the numbers', function (): void {
    $lead = ($this->lead)();
    $this->travel(25)->months();
    $this->artisan('leads:forget');
    expect($lead->refresh()->only(['name', 'email', 'phone', 'message']))->toBe(['name' => 'Removed', 'email' => null, 'phone' => null, 'message' => null])->and(DB::table('lead_events')->whereNotNull('words')->count())->toBe(0);
});

it('shows the enquiry types that SRE chose', function (): void {
    $admin = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $types = $this->actingAs($admin)->get('/admin/enquiry-types')->assertOk()->inertiaProps('places.0.types');
    $types[0]['on'] = false;
    $types[] = ['id' => null, 'label' => 'Body corporate', 'needsWords' => true, 'on' => true];
    $this->put('/admin/enquiry-types', ['place' => 'home', 'types' => $types])->assertSessionHasNoErrors();
    expect(array_column(app(AskTypes::class)->of('home'), 'label'))->toBe(['Price guide', 'Contract', 'Ask something', 'Body corporate'])->and(app(AskTypes::class)->label('visit'))->toBe('See it')->and(array_column(app(AskTypes::class)->of('agent'), 'key'))->toContain('appraisal');
    $this->put('/admin/enquiry-types', ['place' => 'home', 'types' => [[...$types[1], 'label' => '']]])->assertSessionHasErrors('types.0.label');
});

it('keeps what people asked apart from the leads that somebody brought', function (): void {
    $asked = ($this->lead)();
    $new = fn (array $with = []) => $this->actingAs($this->mia)->post('/leads', ['type' => 'seller', 'name' => 'Jenny Marks', 'phone' => '0400 111 222', 'place' => '4 Hill Street, Lara', 'money' => 650000, 'words' => 'Wants to move in March', 'agree' => true, ...$with]);
    $new(['type' => 'friend', 'agree' => false])->assertSessionHasErrors(['type', 'agree']);
    $new(['phone' => null])->assertSessionHasErrors('email');
    $new()->assertSessionHasNoErrors();
    $lead = Lead::query()->where('list', 'own')->sole();
    expect($lead->only(['type', 'about', 'agent_id', 'kind']))->toBe(['type' => 'seller', 'about' => 'Seller, 4 Hill Street, Lara, $650,000', 'agent_id' => $this->mia->id, 'kind' => 'own'])->and($lead->answered_at)->not->toBeNull();
    // The same person is not written down twice.
    $new()->assertRedirect("/leads/{$lead->id}");
    expect(Lead::query()->count())->toBe(2);

    $this->get('/leads')->assertInertia(fn ($page) => $page->has('leads', 1)->where('leads.0.name', 'Jenny Marks')->where('stages.2.name', 'Appointment'));
    $this->get('/enquiries')->assertInertia(fn ($page) => $page->has('leads', 1)->where('leads.0.id', $asked->id)->where('stages.2.name', 'Inspection')->where('numbers.waiting', 1));
    $this->get("/enquiries/{$asked->id}")->assertInertia(fn ($page) => $page->where('house.address', fn (string $home): bool => str_contains($home, 'Bay Road'))->where('house.beds', $this->home->beds)->where('person', null));
    // Stages of one board are never offered on the other.
    $this->put("/leads/{$lead->id}/stage", ['stage' => $asked->stage_id])->assertSessionHasErrors('stage');
    $this->actingAs($this->tom)->get("/leads/{$lead->id}")->assertNotFound();
    $this->post("/enquiries/{$asked->id}/lead", ['type' => 'buyer'])->assertNotFound();

    $this->actingAs($this->mia)->post("/enquiries/{$asked->id}/lead", ['type' => 'buyer'])->assertRedirect("/leads/{$asked->id}");
    expect($asked->refresh()->only(['list', 'type']))->toBe(['list' => 'own', 'type' => 'buyer'])->and($asked->stage->list)->toBe('own');
    $this->get('/enquiries')->assertInertia(fn ($page) => $page->has('leads', 0));
    $this->post("/enquiries/{$asked->id}/lead", ['type' => 'buyer'])->assertStatus(409);
});

it('makes two enquiries of two members who share a phone, and one of a member who asks again', function (): void {
    [$ann, $bob] = [($this->as)(User::factory()->create(['name' => 'Ann']), Role::Buyer), ($this->as)(User::factory()->create(['name' => 'Bob']), Role::Buyer)];
    $this->actingAs($ann);
    ($this->ask)(['name' => 'Ann', 'email' => 'ann@example.test'])->assertOk();
    ($this->ask)(['name' => 'Ann', 'email' => 'ann@example.test'])->assertOk();
    $this->actingAs($bob);
    ($this->ask)(['name' => 'Bob', 'email' => 'bob@example.test'])->assertOk();
    expect(Lead::query()->orderBy('id')->pluck('name')->all())->toBe(['Ann', 'Bob']);
    $this->actingAs($this->mia)->get('/enquiries/'.Lead::query()->where('name', 'Bob')->value('id'))->assertInertia(fn ($page) => $page->where('person.role', 'Member')->has('person.others', 0));
    // A member finds what they asked on their own page, and not among the chats.
    $this->actingAs($bob)->get('/enquiries/chats')->assertOk()->assertInertia(fn ($page) => $page->where('area', 'enquiries')->has('threads', app(Features::class)->enabled('inbox.on', $bob) ? 1 : 0));
    $this->get('/enquiries')->assertNotFound();
});

it('shows an enquiry to every agent of the home, and a new one after the old became a lead', function (): void {
    $lead = ($this->lead)();
    $this->actingAs($this->tom)->get("/enquiries/{$lead->id}")->assertNotFound();
    $this->home->update(['with_agents' => [$this->tom->id]]);
    $this->get("/enquiries/{$lead->id}")->assertOk();
    $this->get('/enquiries')->assertInertia(fn ($page) => $page->has('leads', 1));
    $this->actingAs($this->mia)->post("/enquiries/{$lead->id}/lead", ['type' => 'buyer'])->assertRedirect();
    // A lead belongs to who works it.
    $this->actingAs($this->tom)->get('/leads')->assertInertia(fn ($page) => $page->has('leads', 0));
    ($this->ask)()->assertOk();
    $this->actingAs($this->mia)->get('/enquiries')->assertInertia(fn ($page) => $page->has('leads', 1));
});

it('takes the enquiries along when an owner gives the home to an agent', function (): void {
    $seller = User::factory()->create(['name' => 'Sue Seller']);
    ($this->as)($seller, Role::Seller);
    $this->home->update(['by_owner' => true, 'agency_id' => null, 'agent_id' => $seller->id]);
    $lead = ($this->lead)();
    expect($lead->board)->toStartWith('u:');

    $this->home->update(['by_owner' => false, 'agency_id' => $this->agency->id, 'agent_id' => $this->mia->id]);
    $tell = fn () => app(OnListingChanged::class)->handle(new RecordedEvent(['name' => 'listing.changed', 'payload' => ['listing_id' => $this->home->id]]));
    $tell();
    $tell();
    expect($lead->refresh()->only(['board', 'agent_id']))->toBe(['board' => "a:{$this->agency->id}", 'agent_id' => $this->mia->id])
        ->and(DB::table('lead_events')->where(['lead_id' => $lead->id, 'kind' => 'given'])->count())->toBe(1);
});
