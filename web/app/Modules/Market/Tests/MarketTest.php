<?php

declare(strict_types=1);

namespace App\Modules\Market\Tests;

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Market\Accuracy;
use App\Modules\Market\Contracts\PriceRange;
use App\Modules\Market\Contracts\SuburbFacts;
use App\Modules\Market\Load;
use App\Modules\Market\OwnSales;
use App\Modules\Market\Range;
use App\Modules\Market\Sale;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-29 10:00', 'Australia/Melbourne'));
    Storage::fake('local');
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    foreach (['market.prices', 'market.range', 'site.public'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    DB::table('place_suburbs')->insert([
        ['slug' => 'geelong-vic-3220', 'name' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'lat' => -38.147, 'lng' => 144.361, 'homes' => 9000], ['slug' => 'newtown-vic-3220', 'name' => 'Newtown', 'state' => 'VIC', 'postcode' => '3220', 'lat' => -38.152, 'lng' => 144.34, 'homes' => 5000],
        ['slug' => 'lorne-vic-3232', 'name' => 'Lorne', 'state' => 'VIC', 'postcode' => '3232', 'lat' => -38.54, 'lng' => 143.97, 'homes' => 900],
    ]);
    $this->file = Load::query()->create(['what' => 'sales', 'state' => 'VIC', 'publisher' => 'Sample Office', 'licence' => 'Sample', 'link' => 'https://example.test', 'name' => 'a.csv', 'status' => 'ready', 'last_on' => '2027-04-01']);
    $this->sale = fn (int $price, array $with = [], int $daysAgo = 60): Sale => Sale::query()->create(['file_id' => $this->file->id, 'ref' => uniqid(), 'address' => 'x Sample Road, Geelong VIC 3220', 'suburb' => 'geelong-vic-3220', 'state' => 'VIC', 'postcode' => '3220', 'kind' => 'house', 'price' => $price, 'sold_on' => today()->subDays($daysAgo), 'beds' => 3, 'baths' => 2, 'cars' => 1, 'land' => 600, ...$with]);
    $this->facts = ['kind' => 'house', 'suburb' => 'geelong-vic-3220', 'beds' => 3, 'baths' => 2, 'cars' => 1, 'land' => 600];
    $this->of = fn (array $with = [], array $leftOut = []): array|string => app(Range::class)->of([...$this->facts, ...$with], $leftOut);
    $this->person = function (Role $role, bool $isStaff = false): User {
        $user = User::factory()->create(['is_staff' => $isStaff]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, null, 'active')->id])->save();

        return $user;
    };
    $this->open = fn () => DB::table('market_tests')->insert(['day' => today()->toDateString(), 'state' => 'VIC', 'tried' => 100, 'given' => 90, 'inside' => 60, 'close' => 72, 'off' => 8.4]);
});

it('gives a range with every sale it used, and says how alike each one is', function (): void {
    foreach ([700, 710, 720, 730, 740, 750, 760, 770, 780] as $price) {
        ($this->sale)($price * 1000);
    }
    ($this->sale)(1_900_000, ['beds' => 6, 'land' => 4000]);
    $answer = ($this->of)();
    expect($answer['low'])->toBeGreaterThanOrEqual(690_000)->toBeLessThan($answer['middle'])->and($answer['high'])->toBeLessThanOrEqual(785_000)->and($answer['trust'])->toBe('high')->and($answer['isWide'])->toBeFalse()->and($answer['sales'])->toHaveCount(9);
    expect($answer['sales'][0]['why'])->toBe(['Same beds', 'Similar land', 'Sold 2 months ago'])->and($answer['sales'][0]['from'])->toBe('Sample Office');
    // The owner says that one is not like their home.
    $out = $answer['sales'][0]['id'];
    expect(array_column(($this->of)([], [$out])['sales'], 'id'))->not->toContain($out);
    // More beds means other sales.
    expect(($this->of)(['beds' => 4]))->toBeArray();
});

it('gives no range when there are too few sales or they differ too much', function (): void {
    foreach ([700, 710, 720, 730] as $price) {
        ($this->sale)($price * 1000);
    }
    expect(($this->of)())->toContain('Only 4 homes');
    // Suburbs close by count for less, and only when this suburb has too few.
    foreach ([705, 715, 725, 735] as $price) {
        ($this->sale)($price * 1000, ['suburb' => 'newtown-vic-3220']);
    }
    ($this->sale)(300_000, ['suburb' => 'lorne-vic-3232']);
    $answer = ($this->of)();
    expect($answer['isWide'])->toBeTrue()->and($answer['trust'])->toBe('low')->and(array_column($answer['sales'], 'price'))->not->toContain(300_000);
    Sale::query()->delete();
    foreach ([500, 600, 700, 800, 900, 1000, 1100, 1200] as $price) {
        ($this->sale)($price * 1000);
    }
    expect(($this->of)())->toContain('very different prices');
});

it('counts one sale once when it comes from the agent and from the government', function (): void {
    $mark = Sale::mark(null, '12', 'Smith Street', '3220', 750000);
    expect(Sale::mark('', '12', 'SMITH ST', '3220', 750000))->toBe($mark);
    ($this->sale)(750000, ['same' => $mark]);
    $agent = User::factory()->create();
    $home = Listing::query()->create(['agent_id' => $agent->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'sold', 'street_number' => '12', 'street' => 'Smith Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 740000, 'sold_price' => 750000, 'sold_on' => '2027-03-01', 'beds' => 3, 'land_m2' => 610, 'published_at' => now()->subMonths(3)]);
    app(OwnSales::class)->refresh($home->id);
    foreach ([700, 720, 740, 760] as $price) {
        ($this->sale)($price * 1000);
    }
    expect(array_count_values(array_column(($this->of)()['sales'], 'price'))[750000])->toBe(1)->and(array_column(($this->of)()['sales'], 'listing'))->toContain($home->id);
    // The agent hides the price, so it goes.
    $home->update(['show_sold_price' => false]);
    app(OwnSales::class)->refresh($home->id);
    expect(Sale::query()->where('listing_id', $home->id)->exists())->toBeFalse();
});

it('tests itself with only what was known the day before, and shows a state only when it is good enough', function (): void {
    foreach (range(1, 60) as $at) {
        ($this->sale)(700_000 + ($at * 7919) % 60_000, [], $at * 5);
    }
    expect(app(Accuracy::class)->problem('VIC'))->toContain('do not have enough sales');
    expect(app(Accuracy::class)->test())->toBe(60);
    $test = app(Accuracy::class)->now()['VIC'];
    // The oldest ones had too few sales before them.
    expect($test['given'])->toBeLessThan(60)->toBeGreaterThan(50)->and($test['close'])->toBe(100)->and($test['open'])->toBeTrue();
    app(Settings::class)->set('market.least-close', 100, 'test');
    DB::table('market_tests')->update(['close' => 40]);
    expect(app(PriceRange::class)->ask($this->facts, 'VIC')['problem'])->toContain('not close enough yet')->and(app(PriceRange::class)->ask($this->facts, 'NSW')['answer'])->toBeNull();
});

it('lets anyone ask, keeps homes for their owner, and takes a doubt to SRE', function (): void {
    foreach ([700, 710, 720, 730, 740, 750] as $price) {
        $last = ($this->sale)($price * 1000);
    }
    ($this->open)();
    $this->get('/price-range')->assertInertia(fn ($page) => $page->component('market/range')->where('signedIn', false)->where('at', null));
    $this->get('/price-range?suburb=geelong-vic-3220')->assertInertia(fn ($page) => $page->where('at.label', 'Geelong, VIC 3220'));
    $this->get('/price-range?suburb=nowhere')->assertInertia(fn ($page) => $page->where('at', null));
    $this->get('/price-range/how')->assertInertia(fn ($page) => $page->component('market/how')->where('tests.0.close', 80));
    $this->postJson('/price-range', $this->facts)->assertOk()->assertJsonPath('place', 'Geelong, VIC 3220')->assertJsonCount(6, 'answer.sales');
    $this->postJson('/price-range', [...$this->facts, 'suburb' => 'nowhere'])->assertUnprocessable();
    $this->post('/price-range/homes', $this->facts)->assertRedirect('/login');

    [$mine, $other] = [($this->person)(Role::Seller), ($this->person)(Role::Buyer)];
    $this->actingAs($mine)->post('/price-range/homes', [...$this->facts, 'address' => '4 My Street', 'leftOut' => [$last->id]])->assertSessionHasNoErrors();
    $id = (int) DB::table('market_homes')->value('id');
    $this->get('/price-range')->assertInertia(fn ($page) => $page->where('homes.0.name', '4 My Street')->where('homes.0.leftOut', [$last->id]));
    $this->actingAs($other)->get('/price-range')->assertInertia(fn ($page) => $page->has('homes', 0));
    $this->put("/price-range/homes/{$id}", $this->facts)->assertNotFound();
    $this->delete("/price-range/homes/{$id}");
    expect(DB::table('market_homes')->count())->toBe(1);

    $this->postJson("/price-range/sales/{$last->id}/doubt", ['words' => 'This was half of the block.'])->assertOk();
    $staff = ($this->person)(Role::Admin, true);
    $doubt = (int) DB::table('market_doubts')->value('id');
    $this->post("/admin/market/doubts/{$doubt}", ['do' => 'wrong'])->assertNotFound();
    $this->actingAs($staff)->get('/admin/market')->assertInertia(fn ($page) => $page->has('doubts', 1));
    $this->post("/admin/market/doubts/{$doubt}", ['do' => 'wrong'])->assertSessionHasNoErrors();
    expect(array_column(($this->of)()['sales'], 'id'))->not->toContain($last->id);
});

it('reads the middle prices of Victoria, also with the year on its own line', function (): void {
    $this->actingAs(($this->person)(Role::Admin, true));
    $csv = "Median house price,,,,\n,Jan - Mar,Apr - Jun,,Change\nLocality,2026,2026,No of Sales 2026,2025-2026 %\nGEELONG,\"\$810,000\",\"\$825,500\",44,1.9\nLORNE,-,\"\$1,900,000\",3,\nATLANTIS,\"\$1\",\"\$2\",1,1\n";
    $this->post('/admin/market', ['source' => 'vic-houses', 'file' => UploadedFile::fake()->createWithContent('h.csv', $csv)])->assertSessionHasNoErrors();
    $file = Load::query()->latest('id')->first();
    expect($file)->status->toBe('ready')->rows->toBe(3)->skipped->toBe(1)->publisher->toBe('Valuer-General Victoria');
    $line = app(SuburbFacts::class)->of('geelong-vic-3220')['lines'][0];
    expect($line['points'])->toBe([['at' => '2026-03-31', 'price' => 810000], ['at' => '2026-06-30', 'price' => 825500]])->and($line['credit']['name'])->toBe('Valuer-General Victoria')->and($line['span'])->toBe('quarter');
    // Years, and a change over a year.
    $this->post('/admin/market', ['source' => 'vic-units', 'file' => UploadedFile::fake()->createWithContent('u.csv', "Suburb,2024,2025,prelim 2026\nGeelong,500000,520000,546000\n")])->assertSessionHasNoErrors();
    expect(app(SuburbFacts::class)->of('geelong-vic-3220')['lines'][1])->toMatchArray(['label' => 'Units', 'change' => 5.0, 'now' => 546000, 'span' => 'year']);
    $this->get('/suburb/geelong-vic-3220')->assertInertia(fn ($page) => $page->has('prices.lines', 2));
    // Rents: a count and a middle for each quarter, with a region before the name.
    $this->post('/admin/market', ['source' => 'vic-rent-houses', 'file' => UploadedFile::fake()->createWithContent('r.csv', ",,Dec 2025,,Mar 2026,\n,,Count,Median,Count,Median\nBarwon,Geelong,41,\$480,44,\$495\n,Lorne,3,-,2,\$700\n,Group Total,44,480,46,500\n")])->assertSessionHasNoErrors();
    expect(DB::table('market_middles')->where('kind', 'rent-house')->orderBy('ends_on')->orderBy('price')->pluck('price', 'ends_on')->all())->toBe(['2025-12-31' => 480, '2026-03-31' => 700])->and(DB::table('market_middles')->where('kind', 'rent-house')->count())->toBe(3);
    // A file that is not one says so, and nothing changes.
    $this->post('/admin/market', ['source' => 'vic-houses', 'file' => UploadedFile::fake()->createWithContent('x.csv', "a,b\n1,2\n")]);
    expect(Load::query()->latest('id')->first())->status->toBe('failed')->problem->toContain('Locality')->and(DB::table('market_middles')->count())->toBe(9);
    $this->delete("/admin/market/{$file->id}");
    expect(DB::table('market_middles')->where('kind', 'house')->count())->toBe(0);
});

it('reads the sales of New South Wales from a zip in a zip, and leaves out parts of homes', function (): void {
    $line = fn (string $id, string $unit, string $price, string $nature, string $strata, string $part = '0', string $area = '556.4', string $kind = 'M'): string => "B;001;{$id};1;20260601 01:00;;{$unit};12;HUNTER RD;NEWCASTLE;2300;{$area};{$kind};20260501;20260601;{$price};R2;{$nature};RESIDENCE;{$strata};;;{$part};AU{$id};";
    $dat = implode("\r\n", ['A;RTSALEDATA;001;20260601 01:00;VALNET;', $line('11', '', '900000', 'R', ''), $line('12', '4', '610000', 'R', '7'), $line('13', '', '450000', 'V', '', '0', '1.2', 'H'), $line('14', '', '300000', 'R', '', '50'), $line('15', '', '100', 'R', ''), 'Z;1;']);
    $make = function (string $name, string $content): string {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString($name, $content);
        $zip->close();

        return (string) file_get_contents($path);
    };
    $this->actingAs(($this->person)(Role::Admin, true))->post('/admin/market', ['source' => 'nsw-sales', 'file' => UploadedFile::fake()->createWithContent('2026.zip', $make('20260601.zip', $make('001_SALES.DAT', $dat)))])->assertSessionHasNoErrors();
    expect(Load::query()->latest('id')->first())->status->toBe('ready')->rows->toBe(3)->skipped->toBe(2);
    $all = Sale::query()->where('state', 'NSW')->orderBy('price')->get();
    expect($all->pluck('kind')->all())->toBe(['land', 'unit', 'house'])->and($all[0]->land)->toBe(12000)->and($all[2])->address->toBe('12 Hunter Rd, Newcastle NSW 2300')->suburb->toBe('newcastle-nsw-2300')->land->toBe(556);
    // The same file again changes nothing.
    $this->post('/admin/market', ['source' => 'nsw-sales', 'file' => UploadedFile::fake()->createWithContent('001.DAT', $dat)]);
    expect(Sale::query()->where('state', 'NSW')->count())->toBe(3);
});

it('takes another list only with its publisher, licence and page', function (): void {
    $this->actingAs(($this->person)(Role::Admin, true));
    $csv = "Address,Suburb,Postcode,Price,Date,Type,Beds,Land\n4/12 Bay St,Geelong,3220,\"\$512,000\",14/03/2027,Unit,2,\n9 Bay St,Geelong,3220,900000,2027-02-01,House,4,710\n9 Bay St,Geelong,3220,900000,2031-02-01,House,4,710\n";
    $file = fn () => UploadedFile::fake()->createWithContent('own.csv', $csv);
    $this->post('/admin/market', ['source' => 'other-sales', 'state' => 'VIC', 'file' => $file()])->assertSessionHasErrors(['publisher', 'licence', 'link']);
    $this->post('/admin/market', ['source' => 'other-sales', 'state' => 'VIC', 'publisher' => 'Data Co', 'licence' => 'Contract 12', 'link' => 'https://example.test/data', 'file' => $file()])->assertSessionHasNoErrors();
    expect(Sale::query()->orderBy('price')->get(['address', 'kind', 'price', 'beds'])->toArray())->toBe([['address' => '4/12 Bay St, Geelong VIC 3220', 'kind' => 'unit', 'price' => 512000, 'beds' => 2], ['address' => '9 Bay St, Geelong VIC 3220', 'kind' => 'house', 'price' => 900000, 'beds' => 4]]);
});
