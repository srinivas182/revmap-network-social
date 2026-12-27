<?php

declare(strict_types=1);

namespace App\Modules\Places\Tests;

use App\Models\User;
use App\Modules\Places\Contracts\Schools;
use App\Modules\Places\SchoolList;
use App\Modules\Search\Contracts\SearchEngine;
use App\Modules\Search\Filters;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->file = tempnam(sys_get_temp_dir(), 'schools');
    $this->rows = fn (string ...$rows) => file_put_contents($this->file, implode("\n", ['ACARA SML ID,School Name,Suburb,State,Postcode,School Type,School Sector,Status,Latitude,Longitude', ...$rows]));
    ($this->rows)('101,Bay Primary School,Geelong,VIC,3220,Primary,Government,Open,-38.150,144.360', '102,Bay Secondary College,Geelong,VIC,3220,Secondary,Government,Open,-38.160,144.360', '103,"St Mary\'s, Geelong",Geelong,VIC,3220,Combined,Catholic,Open,-38.151,144.361', '104,Old School,Geelong,VIC,3220,Primary,Government,Closed,-38.15,144.36', '105,Far School,Perth,WA,6000,Primary,Non-Gov,Open,-31.95,115.86', '106,Lost School,Geelong,VIC,3220,Primary,Government,Open,,');
    // Bay Primary has a zone with a hole in it.
    $this->zone = function (string $school): void {
        $id = DB::table('place_school_zones')->insertGetId(['state' => 'VIC', 'school' => $school, 'stage' => 'Primary', 'year' => 2027]);
        foreach ([['false', '((144.3,-38.2),(144.4,-38.2),(144.4,-38.1),(144.3,-38.1))'], ['true', '((144.38,-38.12),(144.39,-38.12),(144.39,-38.11),(144.38,-38.11))']] as [$hole, $shape]) {
            DB::insert("insert into place_school_shapes (zone_id, is_hole, shape) values (?, {$hole}, ?::polygon)", [$id, $shape]);
        }
    };
    $this->home = function (int $id, float $lat, float $lng, bool $exact = true, string $market = 'buy'): void {
        User::query()->exists() || User::factory()->create();
        DB::table('listings')->insert(['id' => $id, 'kind' => 'residential', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::insert("insert into search_homes (listing_id, market, status, kind, category, suburb, state, postcode, exact, since, card, place, features, words) values (?, ?, 'active', 'residential', 'House', 'geelong-vic-3220', 'VIC', '3220', ?, now(), ?::jsonb, point(?, ?), '{}', to_tsvector(''))", [$id, $market, $exact ? 'true' : 'false', json_encode(['id' => $id, 'slug' => "home-{$id}", 'photos' => [], 'price' => '$1']), $lng, $lat]);
    };
});

it('loads the list, and refuses one that is cut off', function (): void {
    $this->artisan('places:load-schools', ['file' => $this->file])->assertSuccessful();
    expect(DB::table('place_schools')->orderBy('id')->pluck('slug')->all())->toBe(['bay-primary-school-geelong-vic-101', 'bay-secondary-college-geelong-vic-102', 'st-marys-geelong-geelong-vic-103', 'far-school-perth-wa-105']);
    ($this->rows)('101,Bay Primary School,Geelong,VIC,3220,Primary,Government,Open,-38.150,144.360');
    $this->actingAs(staff())->post('/admin/schools', ['file' => new UploadedFile($this->file, 'schools.csv', 'text/csv', test: true)])->assertSessionHasErrors('file');
    file_put_contents($this->file, "name,suburb\nA,B");
    $this->post('/admin/schools', ['file' => new UploadedFile($this->file, 'schools.csv', 'text/csv', test: true)])->assertSessionHasErrors(['file' => 'This file has no column for: id, state, postcode, type, sector, lat, lng. Save it as CSV with the names in the first row.']);
    expect(DB::table('place_schools')->count())->toBe(4);
    $this->get('/admin/schools')->assertInertia(fn ($page) => $page->where('total', 4)->where('states.VIC', 3)->where('matched', 0));
});

it('finds homes in the zone, or close by when there is no zone', function (): void {
    app(SchoolList::class)->load($this->file);
    ($this->zone)('BAY PRIMARY SCHOOL');
    ($this->home)(1, -38.11, 144.31);
    ($this->home)(2, -38.115, 144.385);
    ($this->home)(3, -38.165, 144.365);
    ($this->home)(4, -38.165, 144.365, false);
    ($this->home)(5, -38.30, 144.36);
    $found = fn (string $school): array => array_column(app(SearchEngine::class)->find(Filters::from(['school' => $school])), 'id');
    // 1 and 3 are in the zone, 2 is in the hole, and nobody knows exactly where 4 is.
    expect($found('bay-primary-school-geelong-vic-101'))->toEqualCanonicalizing([1, 3])->and($found('bay-secondary-college-geelong-vic-102'))->toBe([3])->and($found('no-such-school-1'))->toBe([]);
    $near = app(Schools::class)->near(-38.150, 144.360);
    expect(array_column($near, 'name'))->toBe(['Bay Primary School', "St Mary's, Geelong", 'Bay Secondary College'])->and($near[2]['km'])->toBe(1.1)
        ->and(app(Schools::class)->zonedFor(-38.150, 144.360)[0]['slug'])->toBe('bay-primary-school-geelong-vic-101');
});

it('gives each school a page, and offers schools while someone types', function (): void {
    app(SchoolList::class)->load($this->file);
    ($this->zone)('Bay Primary School');
    ($this->home)(1, -38.15, 144.365);
    $this->get('/school/bay-primary-school-geelong-vic-101')->assertNotFound();
    app(Features::class)->change('site.public', Audience::Everyone, 'test');
    $this->get('/school/bay-primary-school-geelong-vic-101')->assertInertia(fn ($page) => $page->component('site/school')->where('zoned', true)->where('year', 2027)->where('sales', 1)->has('near', 2));
    $this->get('/school/st-marys-geelong-geelong-vic-103')->assertInertia(fn ($page) => $page->where('zoned', false)->where('sales', 1));
    $this->get('/school/another-name-101')->assertRedirect('/school/bay-primary-school-geelong-vic-101')->assertStatus(301);
    $this->get('/school/nothing-999')->assertNotFound();
    $this->getJson('/places/suburbs?q=bay p&schools=1')->assertJson([['slug' => 'bay-primary-school-geelong-vic-101', 'label' => 'Bay Primary School, Geelong VIC', 'school' => true]]);
    $this->getJson('/places/suburbs?q=bay p')->assertExactJson([]);
});

it('names a school once, with all its years', function (): void {
    app(SchoolList::class)->load($this->file);
    ($this->zone)('Bay Primary School');

    foreach (['Secondary, year 10', 'Secondary, year 11', 'Secondary, year 12', 'Secondary, year 7', 'Secondary, year 8', 'Secondary, year 9'] as $stage) {
        ($this->zone)('Bay Secondary College');
        DB::table('place_school_zones')->where('id', DB::table('place_school_zones')->max('id'))->update(['stage' => $stage]);
    }

    foreach (['Hill College' => ['Secondary, year 7', 'Secondary, year 9'], 'Lake College' => ['School'], 'Bay Secondary College' => ['School']] as $school => $stages) {
        foreach ($stages as $stage) {
            ($this->zone)($school);
            DB::table('place_school_zones')->where('id', DB::table('place_school_zones')->max('id'))->update(['stage' => $stage]);
        }
    }

    $zoned = array_column(app(Schools::class)->zonedFor(-38.150, 144.360), 'stage', 'school');
    expect($zoned)->toBe(['Bay Primary School' => 'Primary', 'Bay Secondary College' => 'Secondary, years 7 to 12', 'Lake College' => 'School', 'Hill College' => 'Secondary, years 7 and 9'])
        ->and(app(Schools::class)->zonedFor(-38.150, 144.360))->toHaveCount(4);
});
