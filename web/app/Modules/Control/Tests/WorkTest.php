<?php

declare(strict_types=1);

namespace App\Modules\Control\Tests;

use App\Models\User;
use App\Modules\Adverts\Advert;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Payer;
use App\Modules\Billing\SendRefund;
use App\Modules\Control\Change;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\SecondPerson;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-08 00:00', 'UTC'));
    Mail::fake();
    $this->boss = User::factory()->create(['name' => 'Ana Admin', 'is_staff' => true]);
    $this->sam = User::factory()->create(['name' => 'Sam Adverts', 'is_staff' => true, 'staff_areas' => ['adverts']]);
    $this->advert = fn (array $with = []): Advert => Advert::query()->create([...['spot' => 1, 'postcode' => '3220', 'category' => 'Cleaning', 'business' => 'Bright Clean', 'title' => 'Clean before you move', 'website' => 'https://clean.example.test', 'status' => 'waiting', 'starts_on' => today()->addDay(), 'ends_on' => today()->addDays(30)], ...$with]);
    $this->owner = fn (string $key): ?int => DB::table('work_items')->where('key', $key)->value('owner_id');
    $this->two = fn () => app(Features::class)->change('control.second-person', Audience::Everyone, 'test');
    $this->bill = function (int $total = 60000): Bill {
        $payer = Payer::query()->create(['name' => 'Bay Realty', 'email' => 'bay@example.test']);

        return Bill::query()->create(['payer_id' => $payer->id, 'number' => 'SRE-'.Str::random(5), 'kind' => 'listing', 'status' => 'paid', 'total' => $total, 'gst' => 0, 'intent' => 'pi_1', 'paid_at' => now(), 'issued_on' => today()]);
    };
    $this->withoutMiddleware(EnsureRecentSignIn::class);
});

it('gives everything that waits an owner and a time', function (): void {
    $one = ($this->advert)();
    $two = ($this->advert)(['business' => 'Second']);
    $this->actingAs($this->sam)->get('/admin/work')->assertInertia(fn ($page) => $page->component('control/work')->has('items', 2)->where('items.0.owner', 'Sam Adverts')->where('numbers.mine', 2)->where('items.0.isLate', false));
    // The person whose job it is comes first. The boss may take it over.
    expect(($this->owner)("advert.{$one->id}.new"))->toBe($this->sam->id);
    $this->actingAs($this->boss)->put("/admin/work/advert.{$one->id}.new", ['owner' => $this->boss->id])->assertSessionHasNoErrors();
    $this->artisan('work:remind');
    expect(($this->owner)("advert.{$one->id}.new"))->toBe($this->boss->id);
    // Decided: it is closed, and counted.
    $this->post("/admin/adverts/{$one->id}/approve");
    $this->get('/admin/work')->assertInertia(fn ($page) => $page->has('items', 1)->where('numbers.done', 1)->where('numbers.good', 100));
    // Who leaves gives their work back.
    $this->sam->forceFill(['is_staff' => false])->save();
    $this->artisan('work:remind');
    expect(($this->owner)("advert.{$two->id}.new"))->toBe($this->boss->id);
});

it('shows each person only what they may decide', function (): void {
    ($this->advert)();
    $helper = User::factory()->create(['is_staff' => true, 'staff_areas' => ['support']]);
    $this->actingAs($helper)->get('/admin/work')->assertInertia(fn ($page) => $page->has('items', 0)->where('numbers.waiting', 0));
    $key = DB::table('work_items')->value('key');
    $this->put("/admin/work/{$key}", ['owner' => $helper->id])->assertForbidden();
    $this->actingAs($this->sam)->put("/admin/work/{$key}", ['owner' => $helper->id])->assertSessionHasErrors('owner');
    // Money and people are not on the first page of someone who may not open them.
    $this->actingAs($helper)->get('/admin')->assertInertia(fn ($page) => $page->where('mayAll', false)->where('recent', [])->where('kpis', fn ($kpis): bool => collect($kpis)->every(fn (array $one): bool => ! in_array($one['href'] ?? '', ['/admin/people', '/admin/money', '/admin/listings'], true))));
    $this->actingAs(User::factory()->create())->get('/admin/work')->assertNotFound();
});

it('keeps every page of Admin behind its own part', function (): void {
    $open = ['admin', 'admin/work', 'admin/work/{key}', 'admin/changes/{id}', 'admin/find', 'admin/design-guide', 'admin/sign-in'];
    $bare = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => Str::startsWith($route->uri(), 'admin') && ! in_array($route->uri(), $open, true) && ! collect($route->gatherMiddleware())->contains(fn ($one): bool => is_string($one) && Str::startsWith($one, 'staff:')))->map(fn ($route): string => $route->uri());
    expect($bare->values()->implode(', '))->toBe('');
});

it('tells the owner when it is late, and then everyone who runs SRE', function (): void {
    ($this->advert)();
    $this->artisan('work:remind');
    $told = fn (User $user): int => DB::table('alerts')->where(['user_id' => $user->id, 'kind' => 'work'])->count();
    expect($told($this->sam))->toBe(0);
    $this->travel(25)->hours();
    $this->artisan('work:remind');
    $this->artisan('work:remind');
    expect($told($this->sam))->toBe(1)->and($told($this->boss))->toBe(0);
    $this->travel(24)->hours();
    $this->artisan('work:remind');
    $this->artisan('work:remind');
    expect($told($this->sam))->toBe(1)->and($told($this->boss))->toBe(1);
    $this->actingAs($this->boss)->get('/admin/work?show=late')->assertInertia(fn ($page) => $page->has('items', 1)->where('items.0.isLate', true));
});

it('needs two people for a larger refund, and does it once', function (): void {
    Queue::fake([SendRefund::class]);
    ($this->two)();
    $bill = ($this->bill)();
    $give = fn (float $amount) => $this->actingAs($this->boss)->post("/admin/money/{$bill->id}/refund", ['amount' => $amount, 'reason' => 'Not as promised', 'stop' => true]);
    // Nobody else may open Money, so one person can still work.
    $give(10)->assertSessionHasNoErrors();
    $other = User::factory()->create(['name' => 'Mo Money', 'is_staff' => true, 'staff_areas' => ['money']]);
    $give(400)->assertSessionHasNoErrors();
    expect($bill->refresh()->refunded)->toBe(41000);
    // Together this passes the limit.
    $give(100)->assertSessionHasNoErrors();
    expect($bill->refresh()->refunded)->toBe(41000);
    $change = Change::query()->sole();
    $this->get("/admin/changes/{$change->id}")->assertInertia(fn ($page) => $page->where('change.isMine', true)->where('change.title', 'Send $100 back to Bay Realty'));
    $this->post("/admin/changes/{$change->id}", ['ok' => true])->assertForbidden();
    $this->actingAs($this->sam)->get("/admin/changes/{$change->id}")->assertForbidden();
    $this->actingAs($other)->get('/admin/work')->assertInertia(fn ($page) => $page->has('items', 1)->where('items.0.owner', 'Mo Money'));
    $this->post("/admin/changes/{$change->id}", ['ok' => true])->assertRedirect('/admin/work');
    $this->post("/admin/changes/{$change->id}", ['ok' => true])->assertStatus(409);
    expect($bill->refresh()->refunded)->toBe(51000)->and($bill->refunds()->latest('id')->first()?->user_id)->toBe($this->boss->id);
    expect(DB::table('audit_log')->whereIn('action', ['change.asked', 'change.agreed'])->orderBy('id')->pluck('user_id')->all())->toBe([$this->boss->id, $other->id]);
});

it('needs two people to give access, and never waits to take it away', function (): void {
    ($this->two)();
    $new = ['name' => 'Nia New', 'email' => 'nia@example.test', 'areas' => null, 'reason' => 'Joins the team'];
    $this->actingAs($this->boss)->post('/admin/team', $new)->assertSessionHasNoErrors();
    expect(User::query()->where('email', 'nia@example.test')->exists())->toBeTrue();
    $nia = User::query()->where('email', 'nia@example.test')->sole();
    $nia->forceFill(['password' => 'a-long-password'])->save();
    // From now on there are two who may.
    $this->put("/admin/team/{$this->sam->id}", ['areas' => ['adverts', 'money'], 'reason' => 'Helps with money'])->assertSessionHasNoErrors();
    expect($this->sam->refresh()->staff_areas)->toBe(['adverts']);
    $change = Change::query()->sole();
    $this->actingAs($nia)->post("/admin/changes/{$change->id}", ['ok' => false])->assertSessionHasErrors('answer');
    $this->post("/admin/changes/{$change->id}", ['ok' => false, 'answer' => 'Not needed now'])->assertRedirect('/admin/work');
    expect($this->sam->refresh()->staff_areas)->toBe(['adverts'])->and($change->refresh()->status)->toBe('refused');
    $this->actingAs($this->boss)->put("/admin/team/{$this->sam->id}", ['areas' => ['adverts', 'money'], 'reason' => 'Really needed']);
    $this->actingAs($nia)->post('/admin/changes/'.Change::query()->latest('id')->value('id'), ['ok' => true]);
    expect($this->sam->refresh()->staff_areas)->toBe(['adverts', 'money']);
    $this->actingAs($this->boss)->delete("/admin/team/{$this->sam->id}", ['reason' => 'Left SRE today']);
    expect($this->sam->refresh()->is_staff)->toBeFalse();
    // A question from someone who lost their access is worth nothing.
    $this->actingAs($nia)->post('/admin/team', [...$new, 'email' => 'friend@example.test']);
    $this->actingAs($this->boss)->delete("/admin/team/{$nia->id}", ['reason' => 'Left SRE today']);
    $this->post('/admin/changes/'.Change::query()->latest('id')->value('id'), ['ok' => true])->assertStatus(409);
    expect(User::query()->where('email', 'friend@example.test')->exists())->toBeFalse();
});

it('ends a question nobody answered, and the switch itself needs two', function (): void {
    ($this->two)();
    $nia = User::factory()->create(['is_staff' => true]);
    $this->actingAs($this->boss)->put('/admin/switches/control.second-person', ['audience' => 'off', 'reason' => 'Too slow'])->assertSessionHasNoErrors();
    expect(app(Features::class)->audience('control.second-person'))->toBe(Audience::Everyone);
    $this->put('/admin/settings/billing.gst', ['value' => false, 'reason' => 'Try it'])->assertSessionHasNoErrors();
    expect(app(Settings::class)->real('billing.gst'))->toBeTrue()->and(Change::query()->where('status', 'waiting')->count())->toBe(2);
    $this->travel(8)->days();
    $this->artisan('work:remind');
    expect(Change::query()->where('status', 'ended')->count())->toBe(2);
    $this->put('/admin/settings/billing.gst', ['value' => false, 'reason' => 'Try again']);
    $this->actingAs($nia)->post('/admin/changes/'.Change::query()->latest('id')->value('id'), ['ok' => true]);
    expect(app(Settings::class)->real('billing.gst'))->toBeFalse();
});

it('lets one person try a setting without anyone else seeing it', function (): void {
    $this->actingAs($this->boss)->post('/admin/trial/adverts.check-hours', ['value' => 0])->assertSessionHasErrors('value');
    $this->post('/admin/trial/adverts.check-hours', ['value' => 5])->assertSessionHasNoErrors();
    ($this->advert)();
    $this->get('/admin/modules')->assertInertia(fn ($page) => $page->where('trial', ['Check adverts within this many hours']));
    expect(app(Settings::class)->real('adverts.check-hours'))->toBe(24)->and(DB::table('settings')->count())->toBe(0);
    $this->post('/admin/trial/billing.gst', ['value' => false])->assertStatus(422);
    $this->put('/admin/trial', ['reason' => 'Good for us'])->assertSessionHasNoErrors();
    expect(app(Settings::class)->real('adverts.check-hours'))->toBe(5);
    $this->get('/admin/modules')->assertInertia(fn ($page) => $page->where('trial', []));
    // It can be put back, and the history says who, when and why.
    $this->getJson('/admin/changes-before?kind=setting&key=adverts.check-hours')->assertJsonPath('changes.0.before', 24)->assertJsonPath('changes.0.after', 5)->assertJsonPath('changes.0.why', 'Good for us')->assertJsonPath('changes.0.who', 'Ana Admin');
    $this->put('/admin/settings/adverts.check-hours', ['value' => 24, 'reason' => 'Put back to what it was']);
    expect(app(Settings::class)->real('adverts.check-hours'))->toBe(24);
    $this->actingAs($this->sam)->post('/admin/trial/adverts.check-hours', ['value' => 5])->assertForbidden();
});

it('shows how many wait in the menu, the same number as on the page', function (): void {
    ($this->advert)();
    ($this->advert)(['business' => 'Second']);
    $this->actingAs($this->boss)->get('/admin')->assertInertia(fn ($page) => $page->where('todo', fn ($todo): bool => $todo['/admin/work'] === 2));
    $this->get('/admin/work')->assertInertia(fn ($page) => $page->where('numbers.waiting', 2));
    // Someone who may not decide them sees no number.
    $this->actingAs(User::factory()->create(['is_staff' => true, 'staff_areas' => ['support']]))->get('/admin')->assertInertia(fn ($page) => $page->where('todo', fn ($todo): bool => $todo['/admin/work'] === 0));
});

it('finds people, agencies and homes for SRE, and nothing that someone may not open', function (): void {
    $wes = User::factory()->create(['name' => 'Wes Waits', 'email' => 'wes@example.test']);
    $agency = Agency::query()->create(['name' => 'Harbour Lights Realty', 'owner_id' => $wes->id]);
    app(People::class)->add($wes, Role::Agency, $agency, 'waiting');
    Bill::query()->create(['payer_id' => Payer::query()->create(['name' => 'Harbour Lights Realty', 'email' => 'pay@example.test'])->id, 'number' => 'SRE-77', 'kind' => 'listing', 'status' => 'paid', 'total' => 5500, 'gst' => 500, 'paid_at' => now(), 'issued_on' => today()]);
    $this->actingAs($this->boss)->get('/admin/find?q=harbour')->assertNotFound();
    app(Features::class)->change('control.find', Audience::Everyone, 'test');
    $this->get('/admin')->assertInertia(fn ($page) => $page->where('canFind', true));
    $this->getJson('/admin/find?q=harbour')->assertOk()->assertJsonPath('parts.0.label', 'People and agencies')->assertJsonPath('parts.0.lines.0.title', 'Wes Waits')
        ->assertJsonPath('parts.0.lines.0.href', "/admin/people/{$wes->id}")->assertJsonPath('parts.1.label', 'Invoices')->assertJsonPath('parts.1.lines.0.title', 'SRE-77')->assertJsonCount(2, 'parts');
    expect($this->getJson('/admin/find?q=harbour')->json('parts.0.lines.0.detail'))->toContain('Waits for approval')->toContain('Harbour Lights Realty');
    // One letter, or a sign that means “anything” in the database, finds nothing.
    $this->getJson('/admin/find?q=h')->assertJsonCount(0, 'parts');
    $this->getJson('/admin/find?q=%25%25')->assertJsonCount(0, 'parts');
    $this->actingAs($this->sam)->getJson('/admin/find?q=harbour')->assertOk()->assertJsonCount(0, 'parts');
    $this->actingAs($wes)->get('/admin/find?q=harbour')->assertNotFound();
});

it('names who must agree, and says it when that person never signed in', function (): void {
    ($this->two)();
    $ask = fn () => app(SecondPerson::class)->ask($this->boss, StaffArea::Team, 'people.staff', ['do' => 'add'], 'Give Ann access', 'x', 'She starts today');
    User::query()->where('is_staff', true)->whereKeyNot($this->boss->id)->delete();
    $two = User::factory()->staff()->create(['name' => 'Hana Two', 'last_seen_at' => null]);
    expect($ask())->toBe('Not done yet. Hana Two must agree first, in My work. They have never signed in to SRE, so ask them to sign in.');
    $two->forceFill(['last_seen_at' => now()])->save();
    expect($ask())->toBe('Not done yet. Hana Two must agree first, in My work.');
});
