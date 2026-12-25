<?php

declare(strict_types=1);

namespace App\Modules\Rentals\Tests;

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Rentals\Application;
use App\Modules\Rentals\OnAccountErased;
use App\Modules\Rentals\OnListingChanged;
use App\Modules\Rentals\Paper;
use App\Modules\Rentals\Reference;
use App\Modules\Rentals\RentalsModule;
use App\Modules\Rentals\Renter;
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

    foreach (['module.rentals', 'site.public'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    app(Settings::class)->set('rentals.advice', 'Sample Lawyers, 3 May 2027', 'test');
    app(Settings::class)->set('rentals.states', 'VIC, NSW', 'test');

    $this->make = function (string $name, Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->alerts = fn (User $who): array => DB::table('alerts')->where('user_id', $who->id)->orderBy('id')->pluck('title')->all();
    $this->pam = ($this->make)('Pam Property', Role::PropertyManager, Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => User::factory()->create()->id]));
    $this->rob = ($this->make)('Rob Rival', Role::Agent);
    $this->nina = ($this->make)('Nina Novak', Role::Buyer);
    $this->theo = ($this->make)('Theo Tan', Role::Buyer);
    $this->home = Listing::query()->create(['agent_id' => $this->pam->id, 'agency_id' => Agency::query()->sole()->id, 'kind' => 'residential', 'category' => 'Unit', 'status' => 'active', 'is_rental' => true, 'rent_week' => 520, 'street_number' => '7', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'published_at' => now()]);
    $this->form = ['name' => 'Nina Novak', 'born' => '1995-04-02', 'phone' => '0400 111 222', 'address' => '3 Old Street, Geelong', 'work' => ['employer' => 'Sample Bakery', 'address' => null, 'income' => 1150], 'other' => null, 'homes' => [['address' => '9 Past Lane, Geelong', 'from' => '2024-03', 'to' => '2027-04', 'name' => 'Olga Owner', 'email' => 'olga@example.test', 'phone' => null]], 'people' => [['name' => 'Kim Friend', 'email' => 'kim@example.test', 'phone' => null]]];
    $this->ready = function (User $who): void {
        $this->actingAs($who)->put('/renting/form', [...$this->form, 'name' => $who->name])->assertSessionHasNoErrors();
        $this->post('/renting/papers', ['kind' => 'identity', 'label' => 'Passport', 'file' => UploadedFile::fake()->image('p.jpg')])->assertSessionHasNoErrors();
        $this->post('/renting/papers', ['kind' => 'income', 'label' => 'Payslip', 'file' => UploadedFile::fake()->image('s.jpg')])->assertSessionHasNoErrors();
    };
    $this->apply = function (User $who, array $with = []): Application {
        ($this->ready)($who);
        $this->post("/apply/{$this->home->id}", ['move_on' => '2027-06-01', 'months' => 12, 'people' => 2, 'may_keep' => false, 'sure' => true, ...$with])->assertSessionHasNoErrors()->assertRedirect('/renting');

        return Application::query()->latest('id')->firstOrFail();
    };
});

it('is closed without the name of a lawyer, for a sale and in a state that is off', function (): void {
    expect((new RentalsModule)->settings()[1]->default)->not->toContain('VIC');
    $this->actingAs($this->nina)->get("/apply/{$this->home->id}")->assertOk();
    $this->home->update(['is_rental' => false, 'price' => 500000]);
    $this->get("/apply/{$this->home->id}")->assertNotFound();
    $this->home->update(['is_rental' => true]);
    app(Settings::class)->set('rentals.states', 'NSW, QLD', 'test');
    $this->get("/apply/{$this->home->id}")->assertNotFound();
    app(Settings::class)->set('rentals.states', 'VIC', 'test');
    app(Settings::class)->set('rentals.advice', null, 'test');
    $this->get("/apply/{$this->home->id}")->assertNotFound();
    $this->get('/renting')->assertInertia(fn ($page) => $page->where('open', false));
});

it('keeps one form, encrypted, with two papers of a kind at most', function (): void {
    ($this->ready)($this->nina);
    $raw = (string) json_encode([DB::table('renters')->get(), DB::table('renter_papers')->get()]);
    expect($raw)->not->toContain('Sample Bakery')->not->toContain('1995-04-02')->not->toContain('p.jpg');
    $this->post('/renting/papers', ['kind' => 'identity', 'label' => 'Medicare card', 'file' => UploadedFile::fake()->image('m.jpg')])->assertSessionHasNoErrors();
    $this->post('/renting/papers', ['kind' => 'identity', 'label' => 'Driver licence', 'file' => UploadedFile::fake()->image('d.jpg')])->assertSessionHasErrors('file');
    // There is no box for what an agent may not ask.
    $this->put('/renting/form', [...$this->form, 'work' => ['employer' => 'x', 'bond_disputes' => 'none']])->assertSessionHasErrors('work');
    $paper = Paper::query()->firstOrFail();
    $this->actingAs($this->theo)->get("/renting/papers/{$paper->id}")->assertNotFound();
    $this->actingAs($this->nina)->delete('/renting/form');
    expect(Renter::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('renters'))->toBe([]);
});

it('goes from sent to a yes, and the renter sees each step', function (): void {
    $one = ($this->apply)($this->nina);
    expect(($this->alerts)($this->pam))->toHaveCount(1);
    $this->post("/apply/{$this->home->id}", ['move_on' => '2027-06-01', 'months' => 12, 'people' => 2, 'may_keep' => false, 'sure' => true])->assertSessionHasErrors('form');
    $this->put('/renting/form', [...$this->form, 'phone' => '0499 999 999']);

    $this->actingAs($this->rob)->get("/applications/{$one->id}")->assertNotFound();
    $this->actingAs($this->nina)->get("/applications/{$one->id}")->assertNotFound();
    $this->actingAs($this->pam)->get('/applications')->assertInertia(fn ($page) => $page->has('applications', 1)->where('numbers.new', 1));
    // The agent reads the form as it was that day.
    $this->get("/applications/{$one->id}")->assertInertia(fn ($page) => $page->where('application.status', 'reading')->where('application.form.phone', '0400 111 222')->has('application.papers', 2));
    $this->get("/applications/{$one->id}/papers/0")->assertOk();
    $this->assertDatabaseHas('audit_log', ['action' => 'rental.paper-opened']);

    $this->post("/applications/{$one->id}", ['to' => 'short'])->assertSessionHasNoErrors();
    $this->actingAs($this->nina)->post("/renting/{$one->id}/answer", ['to' => 'accepted'])->assertStatus(409);
    $this->actingAs($this->pam)->post("/applications/{$one->id}", ['to' => 'offered']);
    $this->actingAs($this->nina)->post("/renting/{$one->id}/answer", ['to' => 'accepted'])->assertSessionHasNoErrors();
    expect($one->refresh()->status)->toBe('accepted')->and($one->steps()->pluck('step')->all())->toBe(['sent', 'reading', 'short', 'offered', 'accepted'])->and(($this->alerts)($this->pam))->toContain('Nina Novak said yes to '.$this->home->address());
});

it('asks people who know the renter three fixed questions, once', function (): void {
    $one = ($this->apply)($this->nina);
    $this->actingAs($this->pam)->post("/applications/{$one->id}/references", ['who' => ['homes.0', 'people.0']])->assertSessionHasNoErrors();
    $this->post("/applications/{$one->id}/references", ['who' => ['homes.0', 'people.0', 'people.1']]);
    expect(Reference::query()->count())->toBe(2);
    $olga = Reference::query()->where('kind', 'home')->sole();
    auth()->logout();
    $this->get("/reference/{$olga->token}")->assertInertia(fn ($page) => $page->where('name', 'Nina Novak')->where('home.address', '9 Past Lane, Geelong')->has('asks', 4));
    $this->post("/reference/{$olga->token}", ['dates' => 'Yes', 'rent' => 'She had a dispute', 'care' => 'Well', 'again' => 'Yes'])->assertSessionHasErrors('rent');
    $this->post("/reference/{$olga->token}", ['dates' => 'Yes', 'rent' => 'Always', 'care' => 'Well', 'again' => 'Yes'])->assertSessionHasNoErrors();
    $this->post("/reference/{$olga->token}", ['dates' => 'No', 'rent' => 'Always', 'care' => 'Well', 'again' => 'Yes'])->assertNotFound();
    $this->actingAs($this->pam)->get("/applications/{$one->id}")->assertInertia(fn ($page) => $page->has('references.0.answers', 4)->where('references.1.answers', null));
});

it('gives people who apply together one answer, and always a reason', function (): void {
    $first = ($this->apply)($this->nina);
    $second = ($this->apply)($this->theo, ['code' => strtolower((string) $first->code)]);
    expect($second->group_id)->toBe($first->id);
    $this->actingAs($this->pam)->post("/applications/{$first->id}", ['to' => 'declined'])->assertSessionHasErrors('reason');
    $this->post("/applications/{$first->id}", ['to' => 'declined', 'reason' => 'We did not like them'])->assertSessionHasErrors('reason');
    $this->post("/applications/{$first->id}", ['to' => 'declined', 'reason' => 'The move-in day does not fit'])->assertSessionHasNoErrors();
    expect($second->refresh()->status)->toBe('declined')->and($second->reason)->toBe('The move-in day does not fit')->and(($this->alerts)($this->theo))->toHaveCount(1);
});

it('answers everyone when the home is let, and deletes what nobody needs', function (): void {
    $gone = ($this->apply)($this->nina);
    $kept = ($this->apply)($this->theo, ['may_keep' => true]);
    app(OnListingChanged::class)->handle(new RecordedEvent(['name' => 'listing.changed', 'payload' => ['listing_id' => $this->home->id, 'fields' => ['status'], 'status' => 'let']]));
    expect($gone->refresh()->status)->toBe('gone')->and(Storage::disk('local')->allFiles('rentals'))->toHaveCount(4);
    $this->travel(31)->days();
    $this->artisan('rentals:clock');
    expect($gone->refresh()->form)->toBeNull()->and($kept->refresh()->form)->not->toBeNull()->and(Storage::disk('local')->allFiles('rentals'))->toHaveCount(2);
    $this->actingAs($this->pam)->get("/applications/{$gone->id}")->assertInertia(fn ($page) => $page->where('application.form', null)->where('application.name', 'Deleted'));
    $this->travel(6)->months();
    $this->artisan('rentals:clock');
    expect($kept->refresh()->form)->toBeNull()->and(Storage::disk('local')->allFiles('rentals'))->toBe([])->and(Renter::query()->count())->toBe(2);
    $this->travel(7)->months();
    $this->artisan('rentals:clock');
    expect(Renter::query()->count())->toBe(0);
});

it('wipes everything when an account is closed', function (): void {
    $one = ($this->apply)($this->nina);
    app(OnAccountErased::class)->handle(new RecordedEvent(['name' => 'account.erased', 'payload' => ['user_id' => $this->nina->id]]));
    expect($one->refresh()->only(['status', 'form', 'papers']))->toBe(['status' => 'withdrawn', 'form' => null, 'papers' => null])->and(Storage::disk('local')->allFiles())->toBe([]);
});
