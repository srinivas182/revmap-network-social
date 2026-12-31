<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leads\Lead;
use App\Modules\Leads\Stage;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Reviews\Ask;
use App\Modules\Reviews\Check;
use App\Modules\Reviews\Contracts\AgentStars;
use App\Modules\Reviews\OnAccountErased;
use App\Modules\Reviews\Proofs;
use App\Modules\Reviews\Review;
use App\Platform\Audit\AuditEntry;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    foreach (['module.reviews', 'site.public', 'leads.on', 'inspections.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $person = function (Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create();
        $role === Role::Agency && $agency ??= Agency::query()->create(['name' => "Agency {$user->id}", 'owner_id' => $user->id]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->owner = $person(Role::Agency);
    $this->agency = Agency::query()->sole();
    $this->agent = $person(Role::Agent, $this->agency);
    $this->agent->update(['name' => 'Mia Chen']);
    $this->mate = $person(Role::Agent, $this->agency);
    $this->buyer = $person(Role::Buyer);
    $this->buyer->update(['name' => 'Bella Brown']);
    $this->home = app(Listings::class)->save(new Listing(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '12', 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 700000, 'beds' => 3, 'published_at' => now()->subDays(40)], null);
    $this->sell = function (): void {
        $stage = Stage::query()->create(['board' => "a:{$this->agency->id}", 'name' => 'Won', 'kind' => 'won', 'position' => 9]);
        Lead::query()->create(['board' => $stage->board, 'stage_id' => $stage->id, 'kind' => 'home', 'subject_id' => $this->home->id, 'about' => 'x', 'agent_id' => $this->agent->id, 'person_id' => $this->buyer->id, 'name' => 'Bella', 'agreed' => 'x', 'moved_at' => now()]);
        app(Listings::class)->save($this->home, ['status' => 'sold', 'sold_price' => 710000, 'sold_on' => today()->toDateString()], null);
    };
    $this->ask = fn (): Ask => Ask::query()->firstOrCreate(['agent_id' => $this->agent->id, 'person_id' => $this->buyer->id], ['token' => str_repeat('a', 40), 'how' => 'bought', 'listing_id' => $this->home->id, 'happened_at' => now()]);
    $this->say = fn (array $with = []) => $this->post('/review/'.($this->ask)()->token, ['stars' => 4, 'good' => ['fast'], 'again' => true, 'words' => 'She called every Friday.', 'name' => 'Bella Brown', ...$with]);
    $this->page = fn () => $this->get('/agent/mia-chen-'.$this->agent->id);
});

it('asks the buyer by itself after a sale, once, with one reminder', function (): void {
    Mail::fake();
    ($this->sell)();
    $ask = Ask::query()->sole();
    expect($ask->person_id)->toBe($this->buyer->id)->and($ask->how->value)->toBe('bought');
    $mails = fn (): int => Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->buyer->email))->count();
    $this->artisan('reviews:ask');
    expect($mails())->toBe(0);
    $this->travel(4)->days();
    $this->artisan('reviews:ask');
    $this->artisan('reviews:ask');
    expect($mails())->toBe(1);
    $this->travel(8)->days();
    $this->artisan('reviews:ask');
    $this->artisan('reviews:ask');
    expect($mails())->toBe(2);
});

it('stops asking when someone presses stop, and they can still write', function (): void {
    Mail::fake();
    ($this->sell)();
    $ask = Ask::query()->sole();
    $this->get("/review/{$ask->token}/stop")->assertRedirect();
    $this->travel(5)->days();
    $this->artisan('reviews:ask');
    Mail::assertNothingQueued();
    ($this->say)()->assertRedirect();
    expect(Review::query()->live()->count())->toBe(1);
});

it('shows a review with stars, first name and proof, on the agent and on the home', function (): void {
    ($this->say)(['stars' => 2, 'words' => 'I had to call myself.'])->assertRedirect();
    ($this->page)()->assertInertia(fn ($page) => $page->where('reviews.average', 2)->where('reviews.count', 1)->where('reviews.reviews.list.0.name', 'Bella B.')->where('reviews.reviews.list.0.how', 'Bought a home')->where('reviews.again', 100))->assertSee('aggregateRating', false)->assertDontSee('Bella Brown');
    $home = app(PublicHomes::class)->page($this->home->id);
    $this->get("/property/{$home['slug']}")->assertInertia(fn ($page) => $page->where('stars.of.count', 1));
    expect(app(AgentStars::class)->of([$this->agent->id, $this->mate->id]))->toBe([$this->agent->id => ['average' => 2.0, 'count' => 1]]);
    expect(DB::table('alerts')->where('user_id', $this->agent->id)->value('title'))->toBe('Bella B. gave you 2 stars');
});

it('lets nobody write without a proof', function (): void {
    $this->post('/review/'.str_repeat('z', 40), ['stars' => 1, 'name' => 'Rival'])->assertNotFound();
    $this->actingAs($this->mate);
    expect(app(Proofs::class)->between($this->mate, $this->agent->id))->toBeNull();
    ($this->say)(['stars' => 0])->assertSessionHasErrors('stars');
    ($this->say)(['stars' => 6])->assertSessionHasErrors('stars');
});

it('lets someone who came to an open home write, and not someone who only booked', function (): void {
    $book = fn (?string $came) => DB::table('bookings')->insert(['token' => str()->random(40), 'listing_id' => $this->home->id, 'agent_id' => $this->agent->id, 'person_id' => $this->buyer->id, 'name' => 'Bella', 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay(), 'status' => 'booked', 'came_at' => $came, 'created_at' => now(), 'updated_at' => now()]);
    $book(null);
    $this->actingAs($this->buyer);
    ($this->page)()->assertInertia(fn ($page) => $page->where('reviews.write', null));
    $book((string) now()->subDay());
    ($this->page)()->assertInertia(fn ($page) => $page->where('reviews.write.how', 'Visited a home')->where('reviews.write.done', false));
    $this->get('/reviews')->assertOk()->assertInertia(fn ($page) => $page->has('write', 1)->where('agent', null));
});

it('says under the field that contact details come out, and saves nothing', function (string $words, string $says): void {
    ($this->say)(['words' => $words])->assertSessionHasErrors(['words' => $says]);
    expect(Review::query()->count())->toBe(0);
    ($this->say)(['words' => 'He sold it in 19 days.'])->assertSessionHasNoErrors();
    $review = Review::query()->sole();
    $this->actingAs($this->agent)->post("/reviews/{$review->id}/reply", ['reply' => "Thank you. {$words}"])->assertSessionHasErrors(['reply' => $says]);
    expect($review->refresh()->reply)->toBeNull();
})->with([['Call me on 0412 345 678', 'Take the phone number out. Everyone can read this.'], ['me@home.com', 'Take the email address out. Everyone can read this.'], ['Look at www.rival.com', 'Take the web address out. Everyone can read this.']]);

it('holds rude words, whatever the stars, and SRE decides', function (): void {
    ($this->say)(['stars' => 5, 'words' => 'What a shit agent'])->assertRedirect();
    $review = Review::query()->sole();
    expect($review->status)->toBe('waiting');
    ($this->page)()->assertInertia(fn ($page) => $page->where('reviews.count', 0));
    $staff = staff();
    $this->actingAs($staff)->get('/admin/reviews')->assertInertia(fn ($page) => $page->has('reviews', 1)->where('numbers.todo', 1));
    $this->post("/admin/reviews/{$review->id}", ['live' => false, 'reason' => 'There is a swear word in it.'])->assertRedirect();
    expect($review->refresh()->status)->toBe('off');
    // They write it again, without that word. A person looks once more.
    ($this->say)(['words' => 'She was great.']);
    expect($review->refresh()->status)->toBe('waiting');
    $this->post("/admin/reviews/{$review->id}", ['live' => true, 'reason' => 'It is fine now.']);
    expect($review->refresh()->status)->toBe('live')->and(AuditEntry::query()->where('action', 'reviews.decide')->count())->toBe(2);
});

it('lets the agent answer and complain, but never change or remove a review', function (): void {
    ($this->say)(['stars' => 1, 'words' => 'Not good.']);
    $review = Review::query()->sole();
    $this->actingAs($this->agent)->get('/reviews')->assertInertia(fn ($page) => $page->where('agent.open', 1)->where('agent.count', 1));
    $this->post("/reviews/{$review->id}/reply", ['reply' => 'I am sorry. Please call me.'])->assertRedirect();
    $this->post("/reviews/{$review->id}/complain", ['reason' => 'untrue', 'words' => 'I called.'])->assertRedirect();
    $this->post("/reviews/{$review->id}/complain", ['reason' => 'untrue'])->assertRedirect();
    expect($review->complaints()->count())->toBe(1);
    ($this->page)()->assertInertia(fn ($page) => $page->where('reviews.count', 1)->where('reviews.reviews.list.0.reply', 'I am sorry. Please call me.'));
    $this->post("/admin/reviews/{$review->id}", ['live' => false, 'reason' => 'I do not like it'])->assertNotFound();
    $this->actingAs($this->mate)->post("/reviews/{$review->id}/reply", ['reply' => 'Not mine to answer'])->assertNotFound();
    $this->actingAs(staff())->post("/admin/reviews/{$review->id}", ['live' => true, 'reason' => 'Nothing shows that it is untrue.']);
    expect(DB::table('alerts')->where(['user_id' => $this->agent->id, 'title' => 'The review stays'])->exists())->toBeTrue();
});

it('lets an agent ask a past client of a sold home, and says so', function (): void {
    Mail::fake();
    $this->actingAs($this->agent);
    $ask = ['home' => $this->home->id, 'name' => 'Tom Reed', 'email' => 'tom@somewhere.test', 'was' => 'owner'];
    $this->post('/reviews/invite', $ask)->assertNotFound();
    app(Listings::class)->save($this->home, ['status' => 'sold', 'sold_on' => today()->toDateString()], null);
    $this->post('/reviews/invite', $ask)->assertSessionHasNoErrors();
    $this->post('/reviews/invite', $ask)->assertSessionHasErrors('email');
    $this->post('/reviews/invite', [...$ask, 'email' => $this->mate->email])->assertSessionHasErrors('email');
    $this->post('/reviews/invite', [...$ask, 'email' => $this->agent->email])->assertSessionHasErrors('email');
    $token = Ask::query()->where('email', 'tom@somewhere.test')->value('token');
    auth()->logout();
    $this->get("/review/{$token}")->assertOk();
    $this->post("/review/{$token}", ['stars' => 5, 'name' => 'Tom Reed'])->assertRedirect();
    expect(Review::query()->sole()->card())->toMatchArray(['name' => 'Tom R.', 'how' => 'Sold a home', 'invited' => true]);
});

it('keeps one review for each person and agent, and says when it changed', function (): void {
    ($this->say)();
    $this->travel(1)->days();
    ($this->say)(['stars' => 5]);
    expect(Review::query()->count())->toBe(1)->and(Review::query()->sole()->changed_at)->not->toBeNull()->and(Review::query()->sole()->stars)->toBe(5);
});

it('finds details in words, and leaves normal words alone', function (string $words, bool $isHeld): void {
    expect((new Check)->why($words) !== null)->toBe($isHeld);
})->with([
    ['Sold for $1,250,000 in 19 days at 12 Smith Street 3220', false], ['Call 0412 345 678', true], ['+61 412 345 678', true], ['me@home.com', true], ['see www.rival.com', true], ['What a shit agent', true], ['She was slow. I waited 3 days.', false], ['Scunthorpe is far', false],
]);

it('takes the name off when a member leaves, and shows nothing while the switch is off', function (): void {
    ($this->say)();
    app(OnAccountErased::class)->handle(new RecordedEvent(['name' => 'account.erased', 'payload' => ['user_id' => $this->buyer->id]]));
    expect(Review::query()->sole()->name)->toBe('A former member');
    app(Features::class)->change('module.reviews', Audience::Off, 'test');
    ($this->page)()->assertInertia(fn ($page) => $page->where('reviews', null));
    $this->get('/reviews/rules')->assertNotFound();
});
