<?php

declare(strict_types=1);

namespace App\Modules\Sellers\Tests;

use App\Models\User;
use App\Modules\Billing\Contracts\Packages;
use App\Modules\Listings\Contracts\OwnerGate;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Status;
use App\Modules\Messages\LetterMail;
use App\Modules\People\People;
use App\Modules\Sellers\Ask;
use App\Modules\Sellers\Card;
use App\Modules\Sellers\Desk;
use App\Modules\Sellers\Numbers;
use App\Modules\Sellers\Papers;
use App\Modules\Sellers\Proof;
use App\Modules\Sellers\Report;
use App\Modules\Sellers\Seller;
use App\Modules\Sellers\SellerAnswers;
use App\Modules\Sellers\SellersWork;
use App\Modules\Sellers\StateRule;
use App\Platform\Answers\Asker;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-14 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Storage::fake('local');
    Http::preventStrayRequests();
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['module.sellers', 'sellers.alone', 'sellers.report', 'site.public', 'leads.on', 'inbox.on', 'inspections.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $make = function (string $name, Role $role, bool $isStaff = false): User {
        $user = User::factory()->create(['name' => $name, 'is_staff' => $isStaff]);
        app(People::class)->add($user, $role, null, 'active');

        return $user;
    };
    $this->ann = $make('Ann Archer', Role::Seller);
    $this->mia = $make('Mia Chen', Role::Agent);
    $this->ben = $make('Ben Ford', Role::Agent);
    $this->staff = $make('Sue Staff', Role::Admin, true);
    $this->buyer = $make('Daniel Price', Role::Buyer);
    $this->input = ['kind' => 'residential', 'category' => 'House', 'unit' => null, 'street_number' => '12', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'beds' => 3, 'baths' => 2, 'cars' => 1, 'land_m2' => 600, 'hope' => 700000, 'sell_when' => 'now'];
    $this->card = function (): Card {
        $this->actingAs($this->ann)->post('/sell/cards', $this->input)->assertSessionHasNoErrors();

        return Card::query()->latest('id')->firstOrFail();
    };
    $this->prove = function (Card $card): void {
        $this->actingAs($this->ann)->post("/sell/cards/{$card->id}/proof", ['relation' => 'owner', 'files' => [UploadedFile::fake()->create('rates.pdf', 40, 'application/pdf')], 'signed' => 'Ann Archer', 'agree' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post('/admin/sellers/proofs/'.Proof::query()->latest('id')->value('id'), ['ok' => true])->assertSessionHasNoErrors();
    };
    $this->ask = function (Card $card, User $agent): Ask {
        $this->actingAs($this->ann)->post("/sell/cards/{$card->id}/ask", ['agent' => $agent->id, 'phone' => '0400 000 000', 'agree' => true, 'agreement' => Desk::agreement($agent->name)])->assertSessionHasNoErrors();

        return Ask::query()->latest('id')->firstOrFail();
    };
    $this->offer = ['way' => 'percent', 'percent' => 2, 'marketing' => 3000, 'days' => 60, 'answer' => 'Happy to help.'];
    $this->finish = fn (int $id) => Listing::query()->findOrFail($id)->update(['headline' => 'A bright home near the bay', 'description' => str_repeat('Bright rooms and a quiet garden near the bay. ', 5)]) && Listing::query()->findOrFail($id)->media()->createMany(array_map(fn (int $at): array => ['kind' => 'photo', 'source' => 'x', 'source_key' => "x{$at}", 'position' => $at, 'status' => 'ready', 'path' => 'x', 'width' => 100, 'height' => 100], [0, 1, 2, 3]));
});

it('keeps a card private, and fixes the address once the papers are in', function (): void {
    $card = ($this->card)();
    $this->get('/sell')->assertOk()->assertInertia(fn ($page) => $page->component('sellers/home')->has('cards', 1)->where('cards.0.step', 'private'));
    $this->get("/sell/cards/{$card->id}")->assertOk()->assertInertia(fn ($page) => $page->where('card.address', '12 Bay Road, Geelong VIC 3220')->where('alone.on', false));
    $this->actingAs($this->mia)->get("/sell/cards/{$card->id}")->assertNotFound();
    $other = User::factory()->create();
    app(People::class)->add($other, Role::Seller, null, 'active');
    $this->actingAs($other)->get("/sell/cards/{$card->id}")->assertNotFound();

    ($this->prove)($card);
    $this->actingAs($this->ann)->put("/sell/cards/{$card->id}", [...$this->input, 'street' => 'Other Road', 'beds' => 4])->assertSessionHasNoErrors();
    expect($card->refresh()->street)->toBe('Bay Road')->and($card->beds)->toBe(4);
});

it('looks at papers with another person, tells the owner, and drops the files after 30 days', function (): void {
    $card = ($this->card)();
    $this->post("/sell/cards/{$card->id}/proof", ['relation' => 'owner', 'files' => [UploadedFile::fake()->create('rates.pdf', 40, 'application/pdf')], 'signed' => 'Bob Other', 'agree' => true])->assertSessionHasNoErrors();
    $proof = Proof::query()->sole();
    expect(app(SellersWork::class)->waiting())->toHaveCount(1)->and(Storage::disk('local')->get($proof->files[0]['path']))->not->toContain('%PDF');
    $this->post("/sell/cards/{$card->id}/proof", ['relation' => 'owner', 'files' => [UploadedFile::fake()->create('b.pdf', 4, 'application/pdf')], 'signed' => 'Ann Archer', 'agree' => true])->assertSessionHasErrors('files');
    $this->get("/admin/sellers/proofs/{$proof->id}")->assertNotFound();
    $this->actingAs($this->staff)->get("/admin/sellers/proofs/{$proof->id}")->assertOk()->assertInertia(fn ($page) => $page->has('doubts', 1)->has('proof.files', 1));
    $this->get("/admin/sellers/proofs/{$proof->id}/files/0")->assertOk();
    $this->post("/admin/sellers/proofs/{$proof->id}", ['ok' => false])->assertSessionHasErrors('reason');
    $this->post("/admin/sellers/proofs/{$proof->id}", ['ok' => false, 'reason' => 'We cannot read your name.'])->assertSessionHasNoErrors();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->ann->email) && $mail->letter->subject === 'We need another paper');

    $this->travel(31)->days();
    app(Papers::class)->dropOld();
    expect($proof->refresh()->files_gone_at)->not->toBeNull()->and(Storage::disk('local')->allFiles('proofs'))->toBe([]);
    expect(fn () => Proof::query()->create(['card_id' => $card->id, 'user_id' => $this->ann->id, 'relation' => 'owner', 'files' => [], 'signed_words' => 'x', 'signed_by' => 'x', 'decided_by' => $this->ann->id]))->toThrow(QueryException::class);
});

it('opens papers again when the yes was too early', function (): void {
    $card = ($this->card)();
    $this->post("/sell/cards/{$card->id}/proof", ['relation' => 'owner', 'files' => [UploadedFile::fake()->create('rates.pdf', 40, 'application/pdf')], 'signed' => 'Bob Other', 'agree' => true])->assertSessionHasNoErrors();
    $proof = Proof::query()->sole();
    $this->actingAs($this->staff)->post("/admin/sellers/proofs/{$proof->id}", ['ok' => true])->assertSessionHasNoErrors();
    $this->get("/admin/sellers/proofs/{$proof->id}")->assertInertia(fn ($page) => $page->has('doubts', 0)->where('mayReopen', true));
    $this->post("/admin/sellers/proofs/{$proof->id}/again")->assertSessionHasErrors('reason');
    $this->post("/admin/sellers/proofs/{$proof->id}/again", ['reason' => 'I pressed yes by mistake'])->assertSessionHasNoErrors();
    expect($proof->refresh()->status)->toBe('waiting');
});

it('lets a seller compare three agents by the whole cost, and choose one', function (): void {
    $card = ($this->card)();
    $ask = ($this->ask)($card, $this->mia);
    ($this->ask)($card, $this->ben);
    $this->post("/sell/cards/{$card->id}/ask", ['agent' => $this->ben->id, 'agree' => true, 'agreement' => Desk::agreement('Ben Ford')])->assertSessionHasErrors('ask');
    $this->actingAs($this->ben)->post("/sellers/asks/{$ask->id}/answer", $this->offer)->assertNotFound();
    $this->actingAs($this->mia)->get('/sellers')->assertOk()->assertInertia(fn ($page) => $page->has('asks', 1)->where('asks.0.contact.name', 'Ann Archer')->where('numbers.waiting', 1));
    $this->post("/sellers/asks/{$ask->id}/answer", $this->offer)->assertSessionHasNoErrors();

    $this->actingAs($this->ann)->get("/sell/cards/{$card->id}")->assertInertia(fn ($page) => $page->where('asks', fn ($asks): bool => collect($asks)->firstWhere('status', 'answered')['cost'] === 17000));
    $this->post("/sell/asks/{$ask->id}/choose")->assertSessionHasErrors('ask');
    ($this->prove)($card);
    $this->actingAs($this->ann)->post("/sell/asks/{$ask->id}/choose")->assertSessionHasNoErrors();
    $home = Listing::query()->sole();
    expect($home->agent_id)->toBe($this->mia->id)->and($home->by_owner)->toBeFalse()->and($home->status)->toBe(Status::Draft)->and($home->street)->toBe('Bay Road')->and($home->price)->toBe(700000)->and($card->refresh()->listing_id)->toBe($home->id);
    expect(Ask::query()->where('agent_id', $this->ben->id)->value('status'))->toBe('closed');
    // The other agent no longer has the details of the owner.
    $this->actingAs($this->ben)->get('/sellers')->assertInertia(fn ($page) => $page->where('asks.0.contact', null));
    $this->actingAs($this->mia)->get("/listings/{$home->id}")->assertOk();
    $this->actingAs($this->ann)->get("/listings/{$home->id}")->assertNotFound();
    $this->get("/sell/homes/{$home->id}")->assertOk();
});

it('ends with an agent under the rules', function (): void {
    $card = ($this->card)();
    $ask = ($this->ask)($card, $this->mia);
    $this->actingAs($this->mia)->post("/sellers/asks/{$ask->id}/answer", $this->offer);
    ($this->prove)($card);
    $this->actingAs($this->ann)->post("/sell/asks/{$ask->id}/choose")->assertSessionHasNoErrors();
    $home = Listing::query()->sole();
    $home->update(['status' => 'active', 'published_at' => now()]);

    $this->post("/sell/asks/{$ask->id}/leave", ['reason' => 'Nobody calls me back.'])->assertSessionHasNoErrors();
    expect($ask->refresh()->status)->toBe('chosen')->and($ask->leave_asked_at)->not->toBeNull();
    $this->actingAs($this->mia)->post("/sellers/asks/{$ask->id}/release", ['ok' => false, 'reason' => 'We have two buyers now.'])->assertSessionHasNoErrors();
    expect($ask->refresh()->leave_asked_at)->toBeNull();

    $this->travel(61)->days();
    $this->actingAs($this->ann)->post("/sell/asks/{$ask->id}/leave", ['reason' => 'It is time to go on.'])->assertSessionHasNoErrors();
    expect($ask->refresh()->status)->toBe('ended')->and($home->refresh()->status)->toBe(Status::Withdrawn)->and($card->refresh()->listing_id)->toBeNull();
    $this->get("/sell/homes/{$home->id}")->assertNotFound();
    // And they can ask again.
    ($this->ask)($card, $this->ben);
});

it('asks SRE to look when the CRM still sends a home after the two parted', function (): void {
    $card = ($this->card)();
    $home = Listing::query()->create(['agent_id' => $this->mia->id, 'external_id' => 'A1', 'source' => 'rex', 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '12', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'published_at' => now()]);
    $ask = $card->asks()->create(['user_id' => $this->ann->id, 'agent_id' => $this->mia->id, 'contact' => ['name' => 'Ann', 'email' => 'a@b.c', 'phone' => null], 'agreed' => 'x', 'status' => 'chosen', 'listing_id' => $home->id, 'stays_until' => today()]);
    $this->post("/sell/asks/{$ask->id}/leave", ['reason' => 'It is time to go on.'])->assertSessionHasNoErrors();
    expect($home->refresh()->status)->toBe(Status::Active)->and(app(SellersWork::class)->waiting())->toBe([]);
    $this->travel(4)->days();
    expect(app(SellersWork::class)->waiting())->toHaveCount(1);
});

it('never lets an unproved home, a closed state or old steps go live without an agent', function (): void {
    $card = ($this->card)();
    $rule = StateRule::query()->findOrFail('VIC');
    $go = fn (array $more = []) => $this->actingAs($this->ann)->post("/sell/cards/{$card->id}/alone", ['version' => 1, 'ticked' => [0], ...$more]);
    $go()->assertSessionHasErrors('alone');
    $words = ['is_open' => true, 'before' => $rule->before, 'later' => $rule->later];
    $this->actingAs($this->staff)->put('/admin/sellers/states/VIC', $words)->assertSessionHasErrors('lawyer');
    $this->put('/admin/sellers/states/VIC', [...$words, 'lawyer' => 'Sample Lawyer', 'lawyer_on' => '2027-04-10'])->assertSessionHasNoErrors();
    $go()->assertSessionHasErrors('alone');
    ($this->prove)($card);
    $go(['ticked' => []])->assertSessionHasErrors('alone');
    $go()->assertSessionHasNoErrors()->assertRedirect();
    $home = Listing::query()->sole();
    expect($home->by_owner)->toBeTrue()->and($home->missing())->not->toBe([]);
    ($this->finish)($home->id);
    expect($home->refresh()->load('media')->missing())->toBe([]);

    // The proved address stays, whatever is sent.
    $this->put("/listings/{$home->id}", ['street' => 'Other Road', 'state' => 'NSW', 'beds' => 5])->assertSessionHasNoErrors();
    expect($home->refresh()->street)->toBe('Bay Road')->and($home->state)->toBe('VIC')->and($home->beds)->toBe(5);

    // New steps ask for a new tick before it can go live.
    $this->actingAs($this->staff)->put('/admin/sellers/states/VIC', [...$words, 'before' => ['Another step.'], 'lawyer' => 'Sample Lawyer', 'lawyer_on' => '2027-04-10'])->assertSessionHasErrors('lawyer_on');
    $this->put('/admin/sellers/states/VIC', [...$words, 'before' => ['Another step.'], 'lawyer' => 'Sample Lawyer', 'lawyer_on' => '2027-04-14'])->assertSessionHasNoErrors();
    expect(app(OwnerGate::class)->missing($home->id, 'VIC'))->toHaveCount(1);
    $this->actingAs($this->ann)->post("/listings/{$home->id}/status", ['status' => 'active'])->assertSessionHasErrors('status');
    $go(['version' => 2])->assertSessionHasNoErrors();
    $this->post("/listings/{$home->id}/status", ['status' => 'active'])->assertSessionHasNoErrors();
    expect($home->refresh()->status)->toBe(Status::Active)->and(Listing::query()->count())->toBe(1);

    // The page says who sells it, without a name, and the owner answers buyers.
    $slug = $this->get("/property/{$home->id}")->headers->get('Location') ?? "/property/{$home->id}";
    $this->actingAs($this->buyer)->get($slug)->assertOk()->assertInertia(fn ($page) => $page->where('page.byOwner', true)->where('agent', null)->where('home.agency', 'For sale by the owner'))->assertDontSee('Archer');
    $form = $this->getJson("/ask/home/{$home->id}")->assertOk()->json();
    expect($form['to'])->toBe('the owner of this home');
    $this->postJson("/ask/home/{$home->id}", ['name' => 'Daniel', 'email' => 'daniel@example.com', 'message' => 'Is it quiet?', 'wants' => ['question'], 'agree' => true, 'agreement' => $form['agreement']])->assertOk();
    $this->actingAs($this->ann)->get('/enquiries')->assertOk()->assertInertia(fn ($page) => $page->has('leads', 1));
    expect(DB::table('leads')->where('agent_id', $this->ann->id)->count())->toBe(1);
    $this->get('/inspections')->assertOk();
    $this->get('/listings/new')->assertNotFound();

    // Later an agent takes over, and the home stays on the site.
    $ask = ($this->ask)($card, $this->mia);
    $this->actingAs($this->mia)->post("/sellers/asks/{$ask->id}/answer", $this->offer);
    $this->actingAs($this->ann)->post("/sell/asks/{$ask->id}/choose")->assertSessionHasNoErrors();
    expect($home->refresh()->agent_id)->toBe($this->mia->id)->and($home->by_owner)->toBeFalse()->and($home->status)->toBe(Status::Active);
});

it('invites the owner of an agent\'s home, and shows numbers without names', function (): void {
    $home = Listing::query()->create(['agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Hill Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000, 'published_at' => now()->subDays(20)]);
    $this->actingAs($this->ben)->getJson("/sellers/home/{$home->id}")->assertNotFound();
    $this->actingAs($this->mia)->postJson("/sellers/home/{$home->id}/invite", ['email' => $this->buyer->email])->assertOk()->assertJsonCount(1, 'sellers');
    $token = Seller::query()->sole()->token;
    // Without an account the button opens "Create your account" with the email filled in. With one it opens signing in.
    auth()->logout();
    $this->get("/sell/join/{$token}")->assertRedirect('/login');
    Seller::query()->update(['email' => 'new.seller@example.test']);
    $this->get("/sell/join/{$token}")->assertRedirect('/join?role=seller')->assertSessionHas('url.intended', url("/sell/join/{$token}"));
    $this->get('/join?role=seller')->assertInertia(fn ($page) => $page->where('email', 'new.seller@example.test'));
    Seller::query()->update(['email' => $this->buyer->email]);
    // The invitation waits on their own page too, so a lost email is no problem. Nobody else sees it.
    expect(DB::table('alerts')->where('user_id', $this->buyer->id)->value('link'))->toBe("/sell/join/{$token}");
    $this->buyer->forceFill(['last_role' => (string) app(People::class)->add($this->buyer, Role::Seller, null, 'active')->id])->save();
    $this->actingAs($this->buyer)->get('/sell')->assertInertia(fn ($page) => $page->has('invites', 1)->where('invites.0.token', $token)->where('invites.0.from', 'Mia Chen'));
    $this->actingAs($this->ann)->get('/sell')->assertInertia(fn ($page) => $page->has('invites', 0));
    $this->actingAs($this->ann)->post("/sell/join/{$token}")->assertForbidden();
    $this->actingAs($this->buyer)->post("/sell/join/{$token}")->assertRedirect("/sell/homes/{$home->id}");
    $this->mia->refresh();

    // The seller reads along only when the agent allows it, and whoever writes is told first.
    $before = $this->actingAs($this->ann)->getJson("/ask/home/{$home->id}")->json('agreement');
    $this->actingAs($this->mia)->putJson("/sellers/home/{$home->id}", ['reads' => true, 'note' => 'Two families come on Saturday.'])->assertOk()->assertJson(['reads' => true]);
    $form = $this->actingAs($this->ann)->getJson("/ask/home/{$home->id}")->json();
    expect($before)->not->toContain('can read')->and($form['agreement'])->toContain('The owner of the home can read the chat');
    $talk = $this->postJson("/ask/home/{$home->id}", ['name' => 'Ann Archer', 'email' => 'ann@secret.test', 'phone' => '0400 111 222', 'message' => 'Is it quiet?', 'wants' => ['question'], 'agree' => true, 'agreement' => $form['agreement']])->json('talk');
    $this->actingAs($this->buyer)->get("/messages/{$talk}")->assertOk()->assertInertia(fn ($page) => $page->where('thread.side', 'owner')->where('thread.name', 'Ann'))->assertDontSee('ann@secret.test');
    $this->postJson("/messages/{$talk}", ['words' => 'Hello', 'key' => 'abcdefgh1'])->assertForbidden();
    $this->actingAs($this->mia)->putJson("/sellers/home/{$home->id}", ['reads' => false])->assertOk();
    $this->actingAs($this->buyer)->get("/messages/{$talk}")->assertNotFound();

    $this->get("/sell/homes/{$home->id}")->assertOk()->assertInertia(fn ($page) => $page->component('sellers/follow')->where('numbers.questions', 1)->where('note.words', 'Two families come on Saturday.')->where('agent.name', 'Mia Chen'))->assertDontSee('Archer');
});

it('counts one person a day, and never the owner, the agent or a robot', function (): void {
    $home = Listing::query()->create(['agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Hill Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000, 'published_at' => now()]);
    $url = (string) $this->get("/property/{$home->id}")->headers->get('Location');
    $look = fn (string $agent) => $this->withHeader('User-Agent', $agent)->get($url)->assertOk();
    $look('Mozilla/5.0 Safari');
    $look('Mozilla/5.0 Safari');
    $look('Googlebot/2.1');
    $this->actingAs($this->mia);
    $look('Mozilla/5.0 Chrome');
    expect((array) DB::table('listing_views')->where('listing_id', $home->id)->first(['people', 'views']))->toBe(['people' => 1, 'views' => 2]);
});

it('sends one report each week, in plain words, until they stop it', function (): void {
    $home = Listing::query()->create(['agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Hill Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000, 'published_at' => now()->subDays(20)]);
    app(Desk::class)->link($home->id, $this->ann->id);
    DB::table('listing_views')->insert([['listing_id' => $home->id, 'day' => '2027-04-06', 'people' => 41, 'views' => 60], ['listing_id' => $home->id, 'day' => '2027-04-01', 'people' => 90, 'views' => 120]]);
    $this->artisan('sellers:reports')->assertSuccessful();
    $this->artisan('sellers:reports')->assertSuccessful();
    $report = Report::query()->sole();
    expect($report->numbers['people'])->toBe(41)->and($report->numbers['peopleBefore'])->toBe(90)->and($report->sent)->toBe(1)->and($report->advice[0])->toContain('No open time');
    $sent = Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => str_contains($mail->letter->subject, '41 people looked'));
    expect($sent)->toHaveCount(1);
    auth()->logout();
    $this->get((string) $sent->first()->letter->stop)->assertOk();
    expect(Seller::query()->sole()->wants_report)->toBeFalse();
    // Advice never speaks of what a home is worth.
    foreach ([true, false] as $alone) {
        foreach (Numbers::advice(['waiting' => 2, 'openTimes' => 0, 'days' => 30, 'people' => 50, 'peopleBefore' => 100, 'questions' => 0, 'photos' => 2, 'shares' => 0], $alone) as $line) {
            expect($line)->not->toMatch('/worth|value|\$/');
        }
    }
});

it('lets the agent ask the seller to pay, and only then may the seller', function (): void {
    // The price guide of Victoria has tests of its own.
    app(Settings::class)->set('listings.guide-needed', false, 'test');
    $this->mock(Packages::class)->shouldReceive('needed')->andReturnTrue()->shouldReceive('names')->andReturn([]);
    app(Features::class)->change('billing.on', Audience::Everyone, 'test');
    $home = Listing::query()->create(['agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'draft', 'street_number' => '1', 'street' => 'Hill Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000, 'beds' => 3, 'baths' => 1, 'land_m2' => 600]);
    app(Desk::class)->link($home->id, $this->ann->id);
    $this->actingAs($this->mia)->postJson("/sellers/home/{$home->id}/pay", ['on' => true])->assertUnprocessable();
    ($this->finish)($home->id);
    $this->actingAs($this->ann)->get('/publish')->assertOk()->assertInertia(fn ($page) => $page->has('homes', 0));
    $this->actingAs($this->mia)->postJson("/sellers/home/{$home->id}/pay", ['on' => true])->assertOk()->assertJson(['asked' => true]);
    $this->actingAs($this->ann)->get('/publish')->assertInertia(fn ($page) => $page->has('homes', 1));
    $this->get("/listings/{$home->id}")->assertNotFound();
    $this->actingAs($this->mia)->postJson("/sellers/home/{$home->id}/pay", ['on' => false])->assertOk();
    $this->actingAs($this->ann)->get('/publish')->assertInertia(fn ($page) => $page->has('homes', 0));
});

it('answers a person who asks how to sell, by what is open', function (): void {
    $look = fn (string $words) => app(SellerAnswers::class)->look($words, new Asker(null, null));
    expect($look('Can I sell my house without an agent?')->text)->toContain('not open here yet');
    StateRule::query()->whereKey('VIC')->update(['is_open' => true]);
    expect($look('Can I sell my house without an agent?')->text)->toContain('Yes, in VIC')->toContain('not legal advice')->and($look('Homes with a pool in Lara'))->toBeNull();
});

it('is not there while the switch is off', function (): void {
    app(Features::class)->change('module.sellers', Audience::Off, 'test');
    $this->actingAs($this->ann)->get('/sell')->assertNotFound();
    $this->actingAs($this->mia)->get('/sellers')->assertNotFound();
    $this->actingAs($this->staff)->get('/admin/sellers')->assertNotFound();
});

it('lets an owner rent out a home through an agent, who pays the package', function (): void {
    $rent = [...Arr::except($this->input, ['hope', 'sell_when']), 'is_rental' => true, 'rent' => 520, 'free_on' => '2027-05-01'];
    $this->actingAs($this->ann)->post('/sell/cards', [...$rent, 'rent' => null])->assertSessionHasErrors(['rent' => 'Type the rent you hope for.']);
    $this->post('/sell/cards', [...$rent, 'kind' => 'land'])->assertSessionHasErrors('kind');
    $this->post('/sell/cards', $rent)->assertSessionHasNoErrors();
    $card = Card::query()->sole();
    expect($card->only(['is_rental', 'rent', 'hope']))->toBe(['is_rental' => true, 'rent' => 520, 'hope' => null]);

    // Never a package, and never without an agent.
    $this->post("/sell/cards/{$card->id}/package", ['campaign' => 'extended'])->assertSessionHasErrors(['package' => 'Your agent pays the package of a home for rent.']);
    StateRule::query()->update(['is_open' => true]);
    $this->post("/sell/cards/{$card->id}/alone", ['version' => 1, 'ticked' => []])->assertSessionHasErrors(['alone' => 'A home for rent goes through an agent.']);

    $this->getJson("/sell/cards/{$card->id}/agents?find=Mia")->assertOk()->assertJsonPath('agents.0.now', 0);
    $one = ($this->ask)($card, $this->mia);
    $two = ($this->ask)($card, $this->ben);
    expect(DB::table('alerts')->where('user_id', $this->mia->id)->pluck('title')->all())->toContain('An owner asks you to rent out a home');
    $this->actingAs($this->mia)->get('/sellers')->assertInertia(fn ($page) => $page->where('asks.0.isRental', true)->where('asks.0.rent', 520)->where('asks.0.freeOn', '2027-05-01')->where('asks.0.paid', null));
    // The form of a sale does not fit here.
    $this->post("/sellers/asks/{$one->id}/answer", $this->offer)->assertSessionHasErrors('weeks');
    $this->post("/sellers/asks/{$one->id}/answer", ['weeks' => '1', 'percent' => '6', 'marketing' => 200, 'days' => 90])->assertSessionHasNoErrors();
    $this->actingAs($this->ben)->post("/sellers/asks/{$two->id}/answer", ['weeks' => '1.5', 'percent' => null, 'marketing' => 0, 'days' => 0])->assertSessionHasNoErrors();

    // 520 and 6% of 27,040 and 200; and 780.
    $this->actingAs($this->ann)->get("/sell/cards/{$card->id}")->assertOk()->assertInertia(fn ($page) => $page->component('sellers/let')->where('card.rent', 520)->where('signing', fn (string $words): bool => str_starts_with($words, 'I may rent out 12 Bay Road'))
        ->where('asks', fn ($asks): bool => collect($asks)->pluck('cost', 'name')->sortKeys()->all() === ['Ben Ford' => 780, 'Mia Chen' => 2342]));
    $this->post("/sell/asks/{$one->id}/choose")->assertSessionHasErrors(['ask' => 'First, show SRE that the home is yours.']);
    ($this->prove)($card);
    $this->actingAs($this->ann)->post("/sell/asks/{$one->id}/choose")->assertSessionHasNoErrors();

    $home = Listing::query()->sole();
    expect($home->only(['is_rental', 'rent_week', 'price', 'agent_id', 'by_owner']))->toBe(['is_rental' => true, 'rent_week' => 520, 'price' => null, 'agent_id' => $this->mia->id, 'by_owner' => false])->and($home->available_on?->toDateString())->toBe('2027-05-01')->and($home->status)->toBe(Status::Draft);
    expect($two->refresh()->status)->toBe('closed');

    // The owner follows it, the agent cannot ask the owner to pay, and "Let" is the end.
    $this->get("/sell/homes/{$home->id}")->assertOk();
    $this->actingAs($this->mia)->getJson("/sellers/home/{$home->id}")->assertJsonPath('canPay', false);
    $home->update(['status' => Status::Let]);
    $this->actingAs($this->ann)->get('/sell')->assertInertia(fn ($page) => $page->where('cards.0.step', 'let')->where('homes.0.isRental', true)->where('homes.0.isEnded', true));
});

it('takes the rent of a year for a shop, and keeps a sale as it was', function (): void {
    $this->actingAs($this->ann)->post('/sell/cards', [...$this->input, 'kind' => 'commercial', 'category' => 'Offices', 'is_rental' => true, 'rent' => 52000])->assertSessionHasNoErrors();
    $shop = Card::query()->sole();
    expect($shop->rentWeek())->toBe(1000)->and($shop->forListing()['terms'])->toBe(['rent_year' => 52000])->and($shop->forListing()['rent_week'])->toBe(1000);

    // A sale ignores what belongs to a rental.
    $sale = ($this->card)();
    $this->put("/sell/cards/{$sale->id}", [...$this->input, 'is_rental' => true, 'rent' => 500])->assertSessionHasNoErrors();
    expect($sale->refresh()->is_rental)->toBeFalse()->and($sale->rent)->toBeNull()->and($sale->forListing()['price'])->toBe(700000);
    expect(app(SellerAnswers::class)->look('How do I rent out my home?', new Asker($this->ann))?->text)->toContain('choose Rent');
});
