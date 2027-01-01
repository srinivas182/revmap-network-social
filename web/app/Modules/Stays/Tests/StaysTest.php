<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Stays\Agreement;
use App\Modules\Stays\Photo;
use App\Modules\Stays\Report;
use App\Modules\Stays\Spot;
use App\Modules\Stays\Stay;
use App\Modules\Stays\StaysWork;
use App\Modules\Stays\Terms;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\Menu;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('media');
    Mail::fake();
    app(Features::class)->change('module.stays', Audience::Everyone, 'test');
    $this->as = function (string $name, Role $role): User {
        $user = User::factory()->create(['name' => $name]);
        app(Memberships::class)->join($user, $role);

        return $user;
    };
    $this->emily = ($this->as)('Emily Stone', Role::Host);
    $this->staff = function (): User {
        $user = User::factory()->create(['name' => 'Ann Staff']);
        $user->forceFill(['is_staff' => true])->save();

        return $user;
    };
    $this->fill = ['title' => 'Quiet garden home', 'kind' => 'House', 'street_number' => '14', 'street' => 'Example Street', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'guests' => 8, 'beds' => 4, 'about' => str_repeat('A calm place near the water. ', 4), 'features' => ['Wifi', 'Pool'], 'prices' => ['1' => 598, '2' => 1100], 'pays' => 'part', 'part' => 30, 'cancel' => 'week', 'site_link' => 'https://www.quietgarden.com.au/book'];
    $this->ready = function (array $more = []): Stay {
        $this->actingAs($this->emily)->post('/host/stays')->assertRedirect();
        $stay = Stay::query()->where('user_id', $this->emily->id)->latest('id')->firstOrFail();
        $this->put("/host/stays/{$stay->id}", [...$this->fill, ...$more])->assertSessionHasNoErrors();

        foreach (range(1, 5) as $one) {
            $this->postJson("/host/stays/{$stay->id}/photos", ['key' => (string) Str::uuid(), 'room' => 'Living', 'photo' => UploadedFile::fake()->image('a.jpg', 1600, 1200)])->assertOk();
        }

        $this->post("/host/stays/{$stay->id}/papers", ['right' => 'owner', 'paper' => UploadedFile::fake()->image('rates.jpg')])->assertSessionHasNoErrors();

        return $stay->refresh();
    };
    $this->send = fn (Stay $stay, array $more = []) => $this->actingAs($this->emily)->post("/host/stays/{$stay->id}/send", ['agree' => true, 'name' => 'Emily Stone', 'version' => 1, ...$more]);
});

it('takes a stay from a draft to the site, with a look by SRE', function (): void {
    $stay = ($this->ready)();
    ($this->send)($stay)->assertSessionHasNoErrors()->assertRedirect('/host');
    expect($stay->refresh()->status)->toBe('waiting')->and(Agreement::query()->sole()->points)->toBe(Terms::FIRST['owner'])->and(app(StaysWork::class)->waiting())->toHaveCount(1);
    // While SRE looks at it, nothing changes.
    $this->put("/host/stays/{$stay->id}", ['title' => 'Something else'])->assertStatus(409);

    $ann = ($this->staff)();
    $this->actingAs($ann)->get("/admin/stays/{$stay->id}")->assertOk()->assertInertia(fn ($page) => $page->component('stays/check')->where('stay.address', '14 Example Street, Torquay VIC 3228')->has('papers', 1));
    $this->get("/admin/stays/{$stay->id}/papers/0")->assertOk();
    $this->post("/admin/stays/{$stay->id}", ['ok' => false])->assertSessionHasErrors('reason');
    $this->post("/admin/stays/{$stay->id}", ['ok' => false, 'reason' => 'The paper shows another address'])->assertSessionHasNoErrors();
    expect($stay->refresh()->status)->toBe('more')->and(DB::table('alerts')->where('user_id', $this->emily->id)->pluck('title')->all())->toBe(['We need something more']);

    ($this->send)($stay)->assertSessionHasNoErrors();
    $this->actingAs($ann)->post("/admin/stays/{$stay->id}", ['ok' => true])->assertSessionHasNoErrors();
    // The address of the page says the town, and never the street.
    expect($stay->refresh()->status)->toBe('live')->and($stay->slug)->toBe("quiet-garden-home-torquay-{$stay->id}")->and($stay->live_at)->not->toBeNull();

    $this->actingAs($this->emily)->put("/host/stays/{$stay->id}/turn", ['on' => false])->assertSessionHasNoErrors();
    expect($stay->refresh()->status)->toBe('off');
    $this->put("/host/stays/{$stay->id}/turn", ['on' => true]);
    expect($stay->refresh()->status)->toBe('live');
});

it('sends nothing that is not finished, and needs a yes to the terms of today', function (): void {
    $this->actingAs($this->emily)->post('/host/stays');
    $stay = Stay::query()->sole();
    ($this->send)($stay)->assertSessionHasErrors(['agree' => 'Still needed: the name, the kind of home, the address, the number of guests, the beds, a few words about it, 5 more photos, what the home has, the price for a night, what happens when they cancel, your right to let it, a paper that shows it.']);
    // An empty draft is opened again, and not made twice.
    $this->post('/host/stays')->assertRedirect("/host/stays/{$stay->id}");

    $stay = ($this->ready)();
    ($this->send)($stay, ['agree' => false])->assertSessionHasErrors('agree');
    ($this->send)($stay, ['name' => 'Emily'])->assertSessionHasErrors('name');
    $points = [...Terms::FIRST['owner'], 'You keep the smoke alarms working.'];
    $this->actingAs($staff = ($this->staff)())->put('/admin/stays/terms', ['reader' => 'owner', 'points' => $points])->assertSessionHasNoErrors();
    ($this->send)($stay)->assertSessionHasErrors(['agree' => 'The terms changed just now. Please read them again.']);
    ($this->send)($stay, ['version' => 2])->assertSessionHasNoErrors();
    expect(Agreement::query()->sole()->points)->toBe($points)->and(Terms::now('guest')['version'])->toBe(1);
});

it('asks for a registration number where the state does', function (): void {
    $stay = ($this->ready)(['suburb' => 'Byron Bay', 'state' => 'NSW', 'postcode' => '2481']);
    ($this->send)($stay)->assertSessionHasErrors(['agree' => 'Still needed: the registration number.']);
    $this->put("/host/stays/{$stay->id}", ['registration' => 'PID-STRA-1234'])->assertSessionHasNoErrors();
    ($this->send)($stay)->assertSessionHasNoErrors();
});

it('keeps the address and the old link of a home that is live', function (): void {
    $stay = ($this->ready)();
    $stay->update(['status' => 'live', 'live_at' => now()]);
    $this->put("/host/stays/{$stay->id}", ['title' => 'New name', 'street' => 'Other Street', 'site_link' => 'https://www.stranger.com/pay'])->assertSessionHasNoErrors();
    expect($stay->refresh()->only(['title', 'street', 'site_link']))->toBe(['title' => 'New name', 'street' => 'Example Street', 'site_link' => 'https://www.quietgarden.com.au/book'])->and($stay->next_links['site_link'])->toBe('https://www.stranger.com/pay');

    $ann = ($this->staff)();
    $this->actingAs($ann)->post("/admin/stays/{$stay->id}", ['ok' => false, 'links' => true, 'reason' => 'This site is of somebody else'])->assertSessionHasNoErrors();
    expect($stay->refresh()->next_links)->toBeNull()->and($stay->site_link)->toBe('https://www.quietgarden.com.au/book');
    $this->actingAs($this->emily)->put("/host/stays/{$stay->id}", ['site_link' => 'https://www.quietgarden.com.au/new']);
    $this->actingAs($ann)->post("/admin/stays/{$stay->id}", ['ok' => true, 'links' => true]);
    expect($stay->refresh()->site_link)->toBe('https://www.quietgarden.com.au/new')->and($stay->status)->toBe('live');
});

it('refuses links that hide where they go, and prices that make no sense', function (string $link): void {
    $this->actingAs($this->emily)->post('/host/stays');
    $id = Stay::query()->sole()->id;
    $this->put("/host/stays/{$id}", ['site_link' => $link])->assertSessionHasErrors('site_link');
    $this->put("/host/stays/{$id}", ['prices' => ['1' => 500, '2' => 400]])->assertSessionHasErrors('prices.2');
    $this->put("/host/stays/{$id}", ['features' => ['Helicopter']])->assertSessionHasErrors();
})->with(['http://www.home.com.au', 'https://10.0.0.1/pay', 'https://bank.com@bad.com', 'https://localhost/x', 'https://home.internal', 'javascript:alert(1)']);

it('shows a stay to nobody but its owner and SRE', function (): void {
    $stay = ($this->ready)(['private_notes' => 'The key is under the pot']);
    expect(DB::table('stays')->value('private_notes'))->not->toContain('key');
    $this->actingAs(($this->staff)())->get("/admin/stays/{$stay->id}")->assertNotFound();
    $other = ($this->as)('Leo Other', Role::Host);
    $this->actingAs($other)->get("/host/stays/{$stay->id}")->assertNotFound();
    $this->put("/host/stays/{$stay->id}", ['title' => 'Mine now'])->assertNotFound();
    $this->delete("/host/stays/{$stay->id}")->assertNotFound();
    $this->get("/admin/stays/{$stay->id}")->assertNotFound();
    $this->actingAs(($this->as)('Mia Guest', Role::Guest))->get('/host')->assertNotFound();
});

it('gives a guest and an owner only their own pages', function (): void {
    $mia = ($this->as)('Mia Guest', Role::Guest);
    $this->actingAs($mia)->get('/dashboard')->assertRedirect('/trips');
    $this->get('/trips')->assertOk()->assertInertia(fn ($page) => $page->component('stays/trips')->where('firstName', 'Mia'));
    $pages = fn (User $user): array => array_column(app(Menu::class)->of($user, app(CurrentRole::class)->all($user)[0]), 'href');
    app(Features::class)->change('search.site', Audience::Everyone, 'test');
    expect($pages($mia))->toContain('/trips')->not->toContain('/search')->not->toContain('/saved')
        ->and($pages($this->emily))->toContain('/host')->not->toContain('/search')->and($pages(($this->as)('Ben Buyer', Role::Buyer)))->toContain('/search')->not->toContain('/trips');
    $this->actingAs($this->emily)->get('/dashboard')->assertRedirect('/host');
});

it('offers the two roles only while Stays is on', function (): void {
    $this->get('/join')->assertInertia(fn ($page) => $page->where('roles', fn ($roles): bool => collect($roles)->pluck('key')->contains('host')));
    app(Features::class)->change('module.stays', Audience::Off, 'test');
    $this->get('/join')->assertInertia(fn ($page) => $page->where('roles', fn ($roles): bool => ! collect($roles)->pluck('key')->contains('host')));
});

it('deletes the photos and papers with the stay', function (): void {
    $stay = ($this->ready)();
    expect(Storage::disk('local')->allFiles('stay-proofs'))->toHaveCount(1);
    $kept = fn (): int => count(Storage::disk('media')->allFiles());
    expect($kept())->toBe(10);
    $this->get(Photo::query()->firstOrFail()->url('s'))->assertOk();
    $this->delete("/host/stays/{$stay->id}")->assertRedirect('/host');
    expect(Stay::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('stay-proofs'))->toBe([])->and(Photo::query()->count())->toBe(0)->and($kept())->toBe(0);
});

it('shows the page of a stay, with the whole price and without the street', function (): void {
    $stay = ($this->ready)(['prices' => ['1' => 598, '3' => 1690], 'cleaning' => 120, 'private_notes' => 'The key is under the pot']);
    $this->get("/stays/{$stay->slug}")->assertOk()->assertInertia(fn ($page) => $page->where('isMine', true)->where('stay.status', 'draft'));
    auth()->logout();
    $this->get("/stays/{$stay->slug}")->assertNotFound();
    ($this->send)($stay);
    $this->actingAs(($this->staff)())->post("/admin/stays/{$stay->id}", ['ok' => true]);
    auth()->logout();
    $slug = $stay->refresh()->slug;
    $days = fn (int $from, int $nights): string => 'arrive='.now()->addDays($from)->toDateString().'&leave='.now()->addDays($from + $nights)->toDateString();
    $seen = $this->get("/stays/{$slug}?{$days(20, 3)}&guests=4");
    $seen->assertOk()->assertInertia(fn ($page) => $page->where('price', ['nights' => 1690, 'cleaning' => 120, 'total' => 1810, 'now' => 543, 'off' => 0])->where('trip.nights', 3)->where('trip.guests', 4)->where('host', 'Emily')->where('canPay', false)->missing('stay.site'));
    expect($seen->getContent())->not->toContain('Example Street')->not->toContain('The key is')->not->toContain('Stone')->not->toContain($this->emily->email);
    // Four nights: as much for each night as in the three.
    $this->get("/stays/{$slug}?{$days(20, 4)}")->assertInertia(fn ($page) => $page->where('price.nights', 2253));
    // Days that make no sense are no days.
    $this->get("/stays/{$slug}?arrive=2020-01-01&leave=2020-01-03")->assertInertia(fn ($page) => $page->where('trip.nights', 0)->where('price', null));
    $this->get("/stays/{$slug}?arrive[]=x&leave=2027-02-31&guests=-4")->assertOk();

    // Booking is open to read for everybody, and opening it counts once.
    $this->get("/trips/new?stay={$slug}&{$days(20, 3)}")->assertOk()->assertInertia(fn ($page) => $page->where('signedIn', false)->where('ways', ['card' => false, 'home' => true])->where('terms.0', Terms::FIRST['guest'][0]));
    $this->get("/trips/new?stay={$slug}&{$days(20, 3)}");
    expect((array) DB::table('stay_days')->sole(['seen', 'went']))->toBe(['seen' => 1, 'went' => 1]);
});

it('lets anyone report a stay, and HQ take it off', function (): void {
    $stay = ($this->ready)();
    $stay->update(['status' => 'live', 'slug' => 'quiet-garden']);
    auth()->logout();
    $this->postJson("/report/stay/{$stay->id}", ['why' => 'nonsense'])->assertStatus(422);
    $this->postJson("/report/stay/{$stay->id}", ['why' => 'fake', 'company_url' => 'x'])->assertOk();
    expect(Report::query()->count())->toBe(0);
    $this->postJson("/report/stay/{$stay->id}", ['why' => 'fake', 'words' => 'I live there'])->assertOk();
    $report = Report::query()->sole();
    expect(array_column(app(StaysWork::class)->waiting(), 'kind'))->toContain('A report about a stay');
    $this->actingAs(($this->staff)())->post("/admin/stays/reports/{$report->id}", ['off' => true])->assertSessionHasErrors('reason');
    $this->post("/admin/stays/reports/{$report->id}", ['off' => true, 'reason' => 'Another person lives there'])->assertSessionHasNoErrors();
    expect($stay->refresh()->status)->toBe('more')->and($report->refresh()->done_at)->not->toBeNull();
    $this->get('/stays/quiet-garden')->assertOk();
    auth()->logout();
    $this->get('/stays/quiet-garden')->assertNotFound();
});

it('keeps only roughly where the home is', function (): void {
    $stay = ($this->ready)();
    $this->mock(PlaceFinder::class)->shouldReceive('locate')->andReturn(['lat' => -38.33, 'lng' => 144.32, 'exact' => true]);
    app(Spot::class)->mark($stay);
    $off = hypot(((float) $stay->near_lat + 38.33) * 111_000, ((float) $stay->near_lng - 144.32) * 87_000);
    expect($off)->toBeGreaterThan(200)->toBeLessThan(650);
});
