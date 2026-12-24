<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Places\Contracts\PlaceFinder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->file = tempnam(sys_get_temp_dir(), 'gnaf');
    // The same columns as the real file. The addresses are made up.
    $rows = [
        'ADDRESS_DETAIL_PID|DATE_CREATED|ADDRESS_LABEL|ADDRESS_SITE_NAME|BUILDING_NAME|FLAT_TYPE|FLAT_NUMBER|LEVEL_TYPE|LEVEL_NUMBER|NUMBER_FIRST|NUMBER_LAST|LOT_NUMBER|STREET_NAME|STREET_TYPE|STREET_SUFFIX|LOCALITY_NAME|STATE|POSTCODE|LEGAL_PARCEL_ID|MB_CODE|ALIAS_PRINCIPAL|PRINCIPAL_PID|PRIMARY_SECONDARY|PRIMARY_PID|GEOCODE_TYPE|LONGITUDE|LATITUDE',
        'P1|||||||||12|||SAMPLE|STREET||GEELONG|VIC|3220|||P||||PC|144.36|-38.15',
        'P2|||||UNIT|2|||12|||SAMPLE|STREET||GEELONG|VIC|3220|||P||||PC|144.3601|-38.1501',
        'P3|||||||||5|||ST ALBANS|ROAD|NORTH|OCEAN GROVE|VIC|3226|||P||||PC|144.52|-38.26',
        'P4|||||||||7|||EXAMPLE|AVENUE||RICHMOND|VIC|3121|||P||||PC|145.0|-37.82',
        'P5|||||||||8|||EXAMPLE|AVENUE||RICHMOND|VIC|3121|||P||||PC|145.002|-37.822',
        'P6|||||||||9|||EXAMPLE|AVENUE||RICHMOND|NSW|2753|||P||||PC|150.75|-33.6',
        'A1|||||||||99|||OTHER NAME|STREET||GEELONG|VIC|3220|||A|P1|||PC|144.36|-38.15',
    ];
    file_put_contents($this->file, implode("\n", $rows));
    $this->artisan('places:load', ['file' => $this->file])->assertSuccessful();
    $this->places = app(PlaceFinder::class);
});

afterEach(fn () => @unlink($this->file));

it('loads addresses and works out suburbs, and may be run again', function (): void {
    $this->artisan('places:load', ['file' => $this->file])->assertSuccessful();
    expect(DB::table('place_addresses')->count())->toBe(6)->and(DB::table('place_suburbs')->pluck('slug')->sort()->values()->all())->toBe(['geelong-vic-3220', 'ocean-grove-vic-3226', 'richmond-nsw-2753', 'richmond-vic-3121']);
});

it('refuses another file', function (): void {
    file_put_contents($this->file, "name|age\na|1");
    $this->artisan('places:load', ['file' => $this->file])->assertFailed();
});

it('finds a home however its street is written', function (string $number, string $street): void {
    expect($this->places->locate(null, $number, $street, 'Geelong', 'VIC', '3220'))->toMatchArray(['exact' => true, 'lat' => -38.15]);
})->with([['12', 'Sample Street'], ['12', 'sample st'], ['12', 'SAMPLE ST.'], ['12-14', 'Sample St']]);

it('finds the unit, keeps St in a name, and falls back to the suburb', function (): void {
    expect($this->places->locate('2', '12', 'Sample St', 'Geelong', 'VIC', '3220')['lat'])->toBe(-38.1501)
        ->and($this->places->locate(null, '5', 'St Albans Rd Nth', 'Ocean Grove', 'VIC', '3226')['exact'])->toBeFalse()
        ->and($this->places->locate(null, '5', 'St Albans Rd N', 'Ocean Grove', 'VIC', '3226')['exact'])->toBeTrue()
        ->and($this->places->locate(null, '1', 'Nowhere St', 'Geelong', 'VIC', '3220')['exact'])->toBeFalse()
        ->and($this->places->locate(null, null, null, 'Atlantis', 'VIC', '3999'))->toBeNull();
});

it('suggests suburbs and addresses while someone types', function (): void {
    $this->getJson('/places/suburbs?q=rich')->assertOk()->assertJsonPath('0.slug', 'richmond-vic-3121')->assertJsonCount(2);
    $this->getJson('/places/suburbs?q=richmond+nsw')->assertJsonPath('0.slug', 'richmond-nsw-2753')->assertJsonCount(1);
    $this->getJson('/places/suburbs?q=322')->assertJsonCount(2);
    $this->getJson('/places/suburbs?q=%25')->assertJsonCount(0);
    $this->getJson('/places/addresses?q=12+sample')->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson('/places/addresses?q=12+sample')->assertJsonPath('0.street', 'Sample Street')->assertJsonCount(2);
    $this->getJson('/places/addresses?q=2/12+Sample+St')->assertJsonPath('0.unit', '2')->assertJsonCount(1);
});
