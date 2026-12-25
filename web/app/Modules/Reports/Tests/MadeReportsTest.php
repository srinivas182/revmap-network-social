<?php

declare(strict_types=1);

namespace App\Modules\Reports\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Payer;
use App\Modules\Leads\Lead;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Listing;
use App\Modules\Market\Load;
use App\Modules\Market\Sale;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Reports\Made;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-29 10:00', 'Australia/Melbourne'));
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    foreach (['reports.on', 'reports.make', 'market.range', 'market.prices', 'leads.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => User::factory()->create()->id]);
    $make = function (string $name, Role $role, ?Agency $agency, bool $isStaff = false): User {
        $user = User::factory()->create(['name' => $name, 'is_staff' => $isStaff]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    [$this->mia, $this->noa, $this->owner, $this->tom, $this->staff] = [$make('Mia Chen', Role::Agent, $this->agency), $make('Noa Bell', Role::Agent, $this->agency), $make('Olga Owner', Role::Agency, $this->agency), $make('Tom Other', Role::Agent, null), $make('Sue Staff', Role::Admin, null, true)];
    $this->home = Listing::query()->create(['agent_id' => $this->mia->id, 'agency_id' => $this->agency->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '3', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 700000, 'beds' => 3, 'published_at' => now()->subDays(40)]);
    DB::table('place_suburbs')->insert(['slug' => 'geelong-vic-3220', 'name' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'lat' => -38.147, 'lng' => 144.361, 'homes' => 9000]);
    foreach (range(0, 9) as $ago) {
        DB::table('listing_views')->insert(['listing_id' => $this->home->id, 'day' => today()->subDays($ago)->toDateString(), 'people' => 5, 'views' => 6]);
    }
});

it('makes a report of a home at once, with a link that ends and can be switched off', function (): void {
    $this->actingAs($this->mia)->post('/reports/home', ['home' => $this->home->id, 'days' => 30])->assertRedirect();
    $made = Made::query()->sole();
    expect($made->sheet['numbers'][0])->toMatchArray(['label' => 'People looked', 'value' => '50'])->and($made->sheet['by'])->toMatchArray(['name' => 'Mia Chen', 'agency' => 'Bay Realty'])->and(array_sum($made->sheet['parts'][0]['values']))->toBe(50);
    $this->get("/reports/{$made->id}")->assertInertia(fn ($page) => $page->component('reports/one')->where('report.link', null));
    expect($this->get("/reports/{$made->id}/pdf")->assertOk()->getContent())->toStartWith('%PDF');
    $this->post("/reports/{$made->id}/share", ['on' => true]);
    $token = $made->refresh()->token;
    auth()->logout();
    $this->get("/report/{$token}")->assertInertia(fn ($page) => $page->component('reports/shared')->where('sheet.title', '3 Bay Road, Geelong VIC 3220'))->assertSee('noindex', false);
    $this->get("/report/{$token}", ['User-Agent' => 'WhatsApp preview']);
    expect($made->refresh()->opened)->toBe(1)->and($this->get("/report/{$token}/pdf")->assertOk()->headers->get('Content-Type'))->toBe('application/pdf');
    // The numbers stay those of the day it was made.
    DB::table('listing_views')->update(['people' => 99]);
    $this->get("/report/{$token}")->assertInertia(fn ($page) => $page->where('sheet.numbers.0.value', '50'));
    $this->travel(91)->days();
    $this->get("/report/{$token}")->assertInertia(fn ($page) => $page->where('sheet', null));
    $this->travelBack();
    $this->actingAs($this->mia)->post("/reports/{$made->id}/share", ['on' => false]);
    $this->get("/report/{$token}")->assertInertia(fn ($page) => $page->where('sheet', null));
});

it('keeps each report with the person and the office it belongs to', function (): void {
    $this->actingAs($this->tom)->post('/reports/home', ['home' => $this->home->id, 'days' => 30])->assertNotFound();
    $this->actingAs($this->mia)->post('/reports/team', ['days' => 30]);
    $me = Made::query()->sole();
    expect($me->kind)->toBe('me')->and(json_encode($me->sheet))->not->toContain('Noa Bell');
    $this->actingAs($this->owner)->post('/reports/team', ['days' => 30]);
    $team = Made::query()->latest('id')->firstOrFail();
    expect($team->kind)->toBe('team')->and(json_encode($team->sheet))->toContain('Noa Bell');
    // Names of colleagues never go out by a link.
    $this->post("/reports/{$team->id}/share", ['on' => true])->assertNotFound();
    $this->actingAs($this->mia)->get("/reports/{$team->id}")->assertNotFound();
    $this->get("/reports/{$team->id}/pdf")->assertNotFound();
    // Someone who left the office cannot read the team report any more.
    $left = app(People::class)->add($this->owner, Role::Agent, null, 'active');
    $this->owner->forceFill(['last_role' => (string) $left->id])->save();
    $this->actingAs($this->owner->refresh())->withSession(['role' => (string) $left->id])->get("/reports/{$team->id}")->assertNotFound();
});

it('puts a price report together from real sales, or says why it cannot', function (): void {
    $ask = ['address' => '9 Bay Road', 'kind' => 'house', 'suburb' => 'geelong-vic-3220', 'beds' => 3, 'land' => 600, 'for' => 'Ann & Bob', 'words' => 'A <b>good</b> time to sell.'];
    $this->actingAs($this->mia)->post('/reports/price', $ask)->assertSessionHasErrors('suburb');
    $file = Load::query()->create(['what' => 'sales', 'state' => 'VIC', 'publisher' => 'Sample Office', 'licence' => 'Sample', 'link' => 'https://example.test', 'name' => 'a.csv', 'status' => 'ready']);
    foreach ([700, 710, 720, 730, 740, 750] as $price) {
        Sale::query()->create(['file_id' => $file->id, 'ref' => (string) $price, 'address' => "{$price} Sample Road, Geelong VIC 3220", 'suburb' => 'geelong-vic-3220', 'state' => 'VIC', 'postcode' => '3220', 'kind' => 'house', 'price' => $price * 1000, 'sold_on' => today()->subDays(40), 'beds' => 3, 'land' => 600]);
    }
    DB::table('market_tests')->insert(['day' => today()->toDateString(), 'state' => 'VIC', 'tried' => 100, 'given' => 90, 'inside' => 60, 'close' => 72, 'off' => 8.4]);
    $this->post('/reports/price', $ask)->assertSessionHasNoErrors();
    $sheet = Made::query()->sole()->sheet;
    expect($sheet['numbers'][0]['value'])->toMatch('/^\$\d{3},\d{3} to \$\d{3},\d{3}$/')->and($sheet['under'])->toContain('For Ann & Bob')->and($sheet['notes'][0])->toContain('not a valuation')->and($sheet['notes'][1])->toContain('80 of 100')->and(array_column($sheet['parts'], 'type'))->toBe(['range', 'words', 'table']);
    expect($this->get('/reports/'.Made::query()->value('id').'/pdf')->getContent())->toStartWith('%PDF');
});

it('gives SRE the same totals as the invoices and the ledger', function (): void {
    $payer = Payer::query()->create(['name' => 'Bay Realty', 'email' => 'a@example.test', 'agency_id' => $this->agency->id]);
    foreach ([[11000, 1000, '2027-04-02', 'listing'], [2200, 200, '2027-03-15', 'credits']] as [$total, $gst, $day, $kind]) {
        Bill::query()->create(['payer_id' => $payer->id, 'number' => "SRE-{$total}", 'status' => 'paid', 'kind' => $kind, 'total' => $total, 'gst' => $gst, 'paid_at' => $day, 'issued_on' => $day]);
    }
    app(Ledger::class)->stand('source:1', [new Balance(Account::Customers, -10000), new Balance(Account::Ready, 3000, $this->mia->id), new Balance(Account::Sre, 7000)], 'received', 'A payment');
    $page = $this->actingAs($this->staff)->get('/admin/reports?months=3')->assertOk()->viewData('page')['props'];
    $line = fn (string $label): array => collect($page['figures'])->firstWhere('label', $label);
    expect($page['months'])->toBe(['2027-02', '2027-03', '2027-04'])->and($line('All income')['values'])->toBe([0, 2000, 10000])->and($line('Earned by members')['total'])->toBe(3000)->and($line('Still owed at the end of the month')['total'])->toBe(3000)->and($line('New agents')['total'])->toBe(3);
    expect(collect($page['checks']['rows'])->firstWhere('label', 'The ledger proves itself')['isRight'])->toBeTrue();
    // Someone changed a line behind our back. The next check says so.
    DB::statement('set constraints all immediate');
    DB::statement('alter table ledger_lines disable trigger ledger_lines_permanent');
    DB::table('ledger_lines')->where('account', 'ready')->update(['cents' => 9000]);
    DB::statement('alter table ledger_lines enable trigger ledger_lines_permanent');
    Cache::flush();
    $rows = $this->get('/admin/reports')->viewData('page')['props']['checks']['rows'];
    expect(collect($rows)->firstWhere('label', 'The ledger proves itself')['isRight'])->toBeFalse();
    expect($this->get('/admin/reports/table?months=3')->assertOk()->streamedContent())->toContain('"All income, $"')->and($this->get('/admin/reports/pdf?months=3')->getContent())->toStartWith('%PDF');
    $this->actingAs($this->owner)->get('/admin/reports')->assertNotFound();
    expect(Lead::query()->count())->toBe(0);
});
