<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** What the test team found on the evening of 29 December. */
beforeEach(function (): void {
    Mail::fake();
    Queue::fake();
    Storage::fake('local');
    foreach (['site.public', 'module.sharing', 'sharing.earn', 'module.network', 'inbox.on', 'module.inbox'] as $switch) {
        rescue(fn () => app(Features::class)->change($switch, Audience::Everyone, 'test'), report: false);
    }
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => User::factory()->create()->id]);
    $this->role = function (string $name, Role $role, ?Agency $at = null): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $at, 'active')->id])->save();

        return $user;
    };
    $this->mia = ($this->role)('Mia Chen', Role::Agent, $this->agency);
    $this->home = app(Listings::class)->save(new Listing(['agency_id' => $this->agency->id, 'agent_id' => $this->mia->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'draft', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220'], $this->mia, 'test');
});

it('says when a photo is there already, and still keeps the new ones', function (): void {
    [$one, $two, $three] = array_map(fn (int $at): UploadedFile => UploadedFile::fake()->image("photo-{$at}.jpg", 1200 + $at, 900), [1, 2, 3]);
    $add = fn (UploadedFile ...$files) => $this->actingAs($this->mia)->post("/listings/{$this->home->id}/photos", ['photos' => $files]);
    $add($one)->assertSessionHasNoErrors();
    $add($two)->assertSessionHasNoErrors();
    $add($one, $three)->assertSessionHasErrors(['photos' => 'This photo is here already, so we did not add it twice. Choose another one.']);
    expect($this->home->media()->count())->toBe(3);
});

it('takes only websites that people can open', function (): void {
    $this->actingAs($this->mia)->post('/profile', ['is_shown' => true, 'links' => ['website' => 'http://localhost']])->assertSessionHasErrors('links.website');
    $this->post('/profile', ['is_shown' => true, 'links' => ['facebook' => 'https://192.168.0.1/me']])->assertSessionHasErrors('links.facebook');
});

it('lets HQ keep adding listings for agents', function (): void {
    $boss = ($this->role)('Olive Owner', Role::Agency, $this->agency);
    $this->actingAs($boss)->get('/listings/new')->assertOk();
    app(Settings::class)->set('listings.by-agency', false, 'test');
    $this->get('/listings/new')->assertRedirect()->assertSessionHas('tone', 'bad');
    $this->get('/listings')->assertInertia(fn ($page) => $page->where('mayAdd', false));
    $this->actingAs($this->mia)->get('/listings/new')->assertOk();
});

it('sends people from an invite link to the page where they join', function (): void {
    $link = $this->actingAs($this->mia)->get('/network')->assertOk()->inertiaProps('link');
    auth()->logout();
    $this->withHeader('User-Agent', 'Mozilla/5.0')->get(parse_url((string) $link, PHP_URL_PATH))->assertRedirect('/join')->assertCookie('sre_introducer');
});
