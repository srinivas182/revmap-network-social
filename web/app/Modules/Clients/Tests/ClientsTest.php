<?php

declare(strict_types=1);

namespace App\Modules\Clients\Tests;

use App\Models\User;
use App\Modules\Clients\Brief;
use App\Modules\Clients\OnAccountErased;
use App\Modules\Clients\Pick;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Search\Indexer;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-05-10 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Storage::fake('local');

    foreach (['module.clients', 'site.public', 'search.site'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->make = function (string $name, Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->alerts = fn (User $who): array => DB::table('alerts')->where('user_id', $who->id)->orderBy('id')->pluck('title')->all();
    $this->omar = ($this->make)('Omar Hunt', Role::BuyersAgent);
    $this->lena = ($this->make)('Lena Lane', Role::Buyer);
    $this->mia = ($this->make)('Mia Chen', Role::Agent);
    $this->sell = function (array $with = []): Listing {
        $home = Listing::query()->create(['agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => (string) random_int(1, 999), 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'beds' => 3, 'price' => 640000, 'published_at' => now(), ...$with]);
        app(Indexer::class)->refresh($home->id);

        return $home;
    };
    $this->start = function (): Brief {
        $this->actingAs($this->omar)->post('/clients', ['name' => 'Lena Lane', 'email' => strtoupper($this->lena->email), 'phone' => '0400 111 222', 'types' => ['House'], 'max' => 700000, 'beds' => 3, 'words' => 'A quiet street'])->assertSessionHasNoErrors();

        return Brief::query()->sole();
    };
    $this->pdf = fn (string $words = 'one'): UploadedFile => UploadedFile::fake()->createWithContent('agreement.pdf', "%PDF-1.4\n{$words}\n%%EOF");
    $this->yes = function (Brief $brief): void {
        $this->actingAs($this->omar)->post("/clients/{$brief->id}/paper", ['paper' => ($this->pdf)(), 'until' => '2027-08-10'])->assertSessionHasNoErrors();
        $this->actingAs($this->lena)->get("/my-search/in/{$brief->token}")->assertRedirect("/my-search/{$brief->id}");
        $this->post("/my-search/{$brief->id}/agree", ['name' => 'Lena Lane', 'sure' => true])->assertSessionHasNoErrors();
    };
});

it('shares homes only after the client said yes, and brings the answer back', function (): void {
    $home = ($this->sell)();
    ($this->sell)(['price' => 900000]);
    $brief = ($this->start)();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->lena->email));
    $this->get("/clients/{$brief->id}")->assertInertia(fn ($page) => $page->where('total', 1)->where('matches.0.id', $home->id)->where('client.mayShare', false));
    $this->post("/clients/{$brief->id}/homes", ['home' => $home->id])->assertSessionHasErrors('home');
    ($this->yes)($brief);
    expect($brief->refresh()->status)->toBe('open')->and($brief->hasAuthority())->toBeTrue();

    $this->actingAs($this->omar)->post("/clients/{$brief->id}/homes", ['home' => $home->id, 'note' => 'Close to the train'])->assertSessionHasNoErrors();
    $this->post("/clients/{$brief->id}/homes", ['address' => '4 Other Road, Belmont', 'price' => '$610,000', 'link' => 'https://example.test/4'])->assertSessionHasNoErrors();
    // The link of a home on this site is that home, so it is there only once.
    // The same address again, written another way, is one line. An address that is on SRE is that home.
    $this->post("/clients/{$brief->id}/homes", ['address' => '4 Other Rd Belmont VIC'])->assertSessionHasErrors('address');
    $this->post("/clients/{$brief->id}/homes", ['link' => url("/property/12-bay-road-{$home->id}")])->assertSessionHasErrors('link');
    expect(Pick::query()->count())->toBe(2);
    $this->post("/clients/{$brief->id}/homes", ['home' => 999999])->assertSessionHasErrors('home');

    $pick = Pick::query()->where('listing_id', $home->id)->sole();
    $this->actingAs($this->lena)->get('/my-search')->assertRedirect("/my-search/{$brief->id}");
    $this->get("/my-search/{$brief->id}")->assertInertia(fn ($page) => $page->has('picks', 2)->where('agent.name', 'Omar Hunt'));
    $this->post("/my-search/{$brief->id}/homes/{$pick->id}", ['answer' => 'yes', 'reply' => 'Can we see it on Saturday?'])->assertSessionHasNoErrors();
    $this->actingAs($this->omar)->get('/clients')->assertInertia(fn ($page) => $page->where('clients.0.liked', 1)->where('answers.0.reply', 'Can we see it on Saturday?'));
    expect(($this->alerts)($this->omar))->toContain('Lena Lane said yes to your agreement', 'Lena Lane answered')->and(($this->alerts)($this->lena))->toBe(['Omar Hunt chose a home for you']);
});

it('opens only for the invited person and the right agent', function (): void {
    $brief = ($this->start)();
    $other = ($this->make)('Cat Cole', Role::Buyer);
    $rival = ($this->make)('Rob Rival', Role::BuyersAgent);
    $this->actingAs($other)->get("/my-search/in/{$brief->token}")->assertInertia(fn ($page) => $page->component('clients/not-yours'));
    $this->get("/my-search/{$brief->id}")->assertNotFound();
    $this->get('/clients')->assertNotFound();
    $this->actingAs($rival)->get("/clients/{$brief->id}")->assertNotFound();
    $this->put("/clients/{$brief->id}", [])->assertNotFound();
    $this->get("/clients/{$brief->id}/paper")->assertNotFound();
    expect($brief->refresh()->user_id)->toBeNull();
    app(Features::class)->change('module.clients', Audience::Off, 'test');
    $this->actingAs($this->omar)->get('/clients')->assertNotFound();
});

it('asks for a new yes when the paper changes or runs out', function (): void {
    $home = ($this->sell)();
    $brief = ($this->start)();
    ($this->yes)($brief);
    $this->actingAs($this->omar)->post("/clients/{$brief->id}/paper", ['paper' => ($this->pdf)('two')])->assertSessionHasNoErrors();
    expect($brief->refresh()->paperState())->toBe('waits');
    $this->post("/clients/{$brief->id}/homes", ['home' => $home->id])->assertSessionHasErrors('home');
    $this->actingAs($this->lena)->post("/my-search/{$brief->id}/agree", ['name' => 'Lena Lane', 'sure' => true]);
    expect($brief->refresh()->paperState())->toBe('agreed');
    $brief->update(['paper_until' => '2027-05-12']);
    $this->travel(5)->days();
    expect($brief->refresh()->paperState())->toBe('over');
    app(Settings::class)->set('clients.needs-paper', false, 'test');
    $this->actingAs($this->omar)->post("/clients/{$brief->id}/homes", ['home' => $home->id])->assertSessionHasNoErrors();
});

it('tells the agent each morning about new homes, once', function (): void {
    ($this->start)();
    $this->travel(20)->hours();
    ($this->sell)();
    ($this->sell)(['beds' => 1]);
    $this->artisan('clients:clock');
    $this->artisan('clients:clock');
    expect(($this->alerts)($this->omar))->toBe(['New homes fit your clients'])->and(DB::table('alerts')->where('user_id', $this->omar->id)->value('words'))->toBe('1 for Lena Lane.');
});

it('ends for both, and forgets a person who leaves', function (): void {
    $brief = ($this->start)();
    ($this->yes)($brief);
    $this->actingAs($this->lena)->post("/my-search/{$brief->id}/leave");
    expect($brief->refresh()->status)->toBe('ended')->and(Storage::disk('local')->allFiles('authorities'))->toHaveCount(1);
    app(OnAccountErased::class)->handle(new RecordedEvent(['name' => 'account.erased', 'payload' => ['user_id' => $this->lena->id]]));
    expect($brief->refresh()->name)->toBe('Closed account')->and($brief->agreed)->toBeNull()->and(Storage::disk('local')->allFiles('authorities'))->toBe([]);
});
