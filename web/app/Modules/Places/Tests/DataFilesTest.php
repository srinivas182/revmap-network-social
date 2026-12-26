<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Integration;
use App\Modules\Places\Contracts\Schools;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->actingAs(staff());
    $this->square = fn (float $lng, float $lat, float $size): array => [[$lng, $lat], [$lng + $size, $lat], [$lng + $size, $lat + $size], [$lng, $lat + $size], [$lng, $lat]];
    $this->zip = function (array $files): string {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        array_walk($files, fn (string $body, string $name) => $zip->addFromString($name, $body));
        $zip->close();

        return (string) file_get_contents($path);
    };
    $this->load = function (string $service, array $keys): string {
        $this->put("/admin/integrations/{$service}", $keys)->assertSessionHasNoErrors();
        $this->post("/admin/integrations/{$service}/test");
        $this->put("/admin/integrations/{$service}/switch", ['on' => true])->assertSessionHasNoErrors();

        return (string) Integration::query()->find($service)?->note;
    };
});

it('loads school zones when Admin switches them on, and respects a hole in a zone', function (): void {
    $file = (string) json_encode(['type' => 'FeatureCollection', 'features' => [
        ['type' => 'Feature', 'properties' => ['ENTITY_CODE' => 1, 'Campus_Name' => 'Bay Primary School'], 'geometry' => ['type' => 'Polygon', 'coordinates' => [($this->square)(144.0, -38.5, 1.0), ($this->square)(144.4, -38.1, 0.1)]]],
        ['type' => 'Feature', 'properties' => ['Campus_Name' => 'Hill Primary School'], 'geometry' => ['type' => 'MultiPolygon', 'coordinates' => [[($this->square)(150.0, -30.0, 1.0)], [($this->square)(144.4, -38.1, 0.1)]]]],
    ]]);
    Http::fake(['*' => Http::response(($this->zip)(['zones/Primary_Integrated_2027.geojson' => $file, 'read me.txt' => 'x']))]);

    expect(($this->load)('school-zones', ['address' => 'https://www.education.vic.gov.au/zones.zip', 'year' => '2027']))->toStartWith('2 school zones for 2027');
    $schools = app(Schools::class);
    expect($schools->zonedFor(-38.3, 144.2))->toBe([['school' => 'Bay Primary School', 'stage' => 'Primary', 'year' => 2027, 'slug' => null]])
        ->and(array_column($schools->zonedFor(-38.05, 144.45), 'school'))->toBe(['Hill Primary School'])->and($schools->zonedFor(-20, 120))->toBe([]);
});

it('keeps the zones it has when a new file is wrong, and says why', function (string $body, string $why): void {
    DB::table('place_school_zones')->insert(['state' => 'VIC', 'school' => 'Old School', 'stage' => 'Primary', 'year' => 2026]);
    Http::fake(['*' => Http::response(($this->zip)(['zones.geojson' => $body]))]);

    try {
        $note = ($this->load)('school-zones', ['address' => 'https://www.education.vic.gov.au/zones.zip', 'year' => '2027']);
    } catch (RuntimeException) {
        $note = (string) Integration::query()->find('school-zones')?->note;
    }

    expect($note)->toContain($why)->and(DB::table('place_school_zones')->value('school'))->toBe('Old School');
})->with([
    'metres' => ['{"features":[{"properties":{"school":"A"},"geometry":{"type":"Polygon","coordinates":[[[2500000,2400000],[2500001,2400000],[2500000,2400001],[2500000,2400000]]]}}]}', 'latitude and longitude'],
    'other columns' => ['{"features":[{"properties":{"code":"1"},"geometry":{"type":"Polygon","coordinates":[[[1,1],[2,1],[1,2],[1,1]]]}}]}', 'could not find the school name'],
]);

it('loads the zones with one press on the page of the schools, and says what is wrong with an address', function (): void {
    $file = (string) json_encode(['type' => 'FeatureCollection', 'features' => [['type' => 'Feature', 'properties' => ['Campus_Name' => 'Bay Primary School'], 'geometry' => ['type' => 'Polygon', 'coordinates' => [($this->square)(144.0, -38.5, 1.0)]]]]]);
    Http::fake(fn () => Http::response(($this->zip)(['zones/Primary_2027.geojson' => $file])));
    $this->get('/admin/schools')->assertInertia(fn ($page) => $page->where('file.on', false)->where('file.values.year', '2027'));
    $this->post('/admin/schools/zones', ['address' => 'http://bad.test/x.zip', 'year' => '2027'])->assertSessionHasErrors('address');
    $address = 'https://www.education.vic.gov.au/zones.zip';
    $this->post('/admin/schools/zones', ['address' => $address, 'year' => '2027'])->assertSessionHasNoErrors();
    expect(DB::table('place_school_zones')->pluck('school')->all())->toBe(['Bay Primary School']);
    // The same file again, such as after the state put it right.
    DB::table('place_school_zones')->delete();
    $this->post('/admin/schools/zones', ['address' => $address, 'year' => '2027'])->assertSessionHasNoErrors();
    expect(DB::table('place_school_zones')->count())->toBe(1);
    $this->actingAs(User::factory()->create())->post('/admin/schools/zones', ['address' => $address, 'year' => '2027'])->assertNotFound();
});
