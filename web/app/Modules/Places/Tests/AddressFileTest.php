<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Integration;
use App\Modules\Places\PlaceFile;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->rows = "ADDRESS_DETAIL_PID|FLAT_NUMBER|NUMBER_FIRST|STREET_NAME|STREET_TYPE|STREET_SUFFIX|LOCALITY_NAME|STATE|POSTCODE|ALIAS_PRINCIPAL|LONGITUDE|LATITUDE\nP1||3|SAMPLE|STREET||GEELONG|VIC|3220|P|144.36|-38.15\nP2||9|EXAMPLE|AVENUE||RICHMOND|NSW|2753|P|150.75|-33.6";
    $this->zip = function (array $files): string {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        array_walk($files, fn (string $body, string $name) => $zip->addFromString($name, $body));
        $zip->close();

        return (string) file_get_contents($path);
    };
    $this->start = fn (string $body, array $with = []) => $this->postJson('/admin/addresses', ['name' => 'G-NAF-CORE.zip', 'size' => strlen($body), 'states' => ['VIC'], ...$with]);
    $this->piece = fn (int $id, int $at, string $body) => $this->call('PUT', "/admin/addresses/{$id}/piece?at={$at}", server: ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], content: $body);
    $this->actingAs(staff());
});

it('takes the file in pieces, goes on where it stopped, and reads a ZIP inside a ZIP', function (): void {
    $body = ($this->zip)(['GNAF Core EULA.pdf' => 'x', 'G-NAF-CORE_202611.zip' => ($this->zip)(['Core/GNAF_CORE.psv' => $this->rows])]);
    $half = intdiv(strlen($body), 2);
    $id = ($this->start)($body)->assertOk()->assertJson(['got' => 0])->json('id');
    ($this->piece)($id, 0, substr($body, 0, $half))->assertOk()->assertJson(['got' => $half, 'done' => false]);
    // The same piece once more, and one from too far on: neither does harm.
    ($this->piece)($id, 0, substr($body, 0, $half))->assertJson(['got' => $half]);
    ($this->piece)($id, $half + 5, 'xx')->assertJson(['got' => $half]);
    ($this->start)($body)->assertJson(['id' => $id, 'got' => $half]);
    ($this->piece)($id, $half, substr($body, $half).'more than it should be')->assertJson(['got' => strlen($body), 'done' => true]);

    $one = PlaceFile::query()->sole();
    expect($one->status)->toBe('done')->and($one->note)->toContain('1 addresses and 1 suburbs')->and(is_file($one->path()))->toBeFalse();
    expect(DB::table('place_addresses')->pluck('suburb')->all())->toBe(['Geelong'])->and(Integration::query()->find('gnaf')?->is_on)->toBeTrue();
    $this->get('/admin/addresses')->assertOk()->assertInertia(fn ($page) => $page->where('total', 1)->where('states.VIC', 1)->where('file.status', 'done'));
});

it('says what is wrong with another file, and keeps what was there', function (): void {
    foreach ([($this->zip)(['read me.txt' => 'x']) => 'There is no GNAF_CORE.psv', "name|age\na|1" => 'This is not a G-NAF Core file'] as $body => $words) {
        $id = ($this->start)((string) $body)->json('id');
        try {
            ($this->piece)($id, 0, (string) $body);
        } catch (RuntimeException) {
        }
        expect(PlaceFile::query()->find($id)->status)->toBe('failed')->and(PlaceFile::query()->find($id)->note)->toContain($words)->toContain('still in use');
    }

    ($this->start)('x', ['name' => 'photo.jpg'])->assertJsonValidationErrors('name');
    ($this->start)('x', ['states' => []])->assertJsonValidationErrors('states');
    ($this->start)('x', ['size' => 6 * 1024 ** 3])->assertJsonValidationErrors('size');
});

it('goes on by itself after it was cut off', function (): void {
    $body = ($this->zip)(['australia_gnaf_core.psv' => $this->rows, 'australia_gnaf_core_retired.psv' => 'x']);
    $id = ($this->start)($body, ['states' => ['VIC', 'NSW']])->json('id');
    $one = PlaceFile::query()->find($id);
    file_put_contents($one->path(), $body);
    $one->update(['status' => 'reading', 'got' => strlen($body), 'note' => '2,000 addresses are in.']);
    $this->artisan('places:tidy')->assertSuccessful();
    expect($one->refresh()->status)->toBe('reading');
    $this->travel(7)->minutes();
    $this->artisan('places:tidy')->assertSuccessful();
    expect($one->refresh()->status)->toBe('done')->and(DB::table('place_addresses')->count())->toBe(2);
});

it('is for people of SRE only, and throws a half file away', function (): void {
    $id = ($this->start)('0123456789')->json('id');
    ($this->piece)($id, 0, '01234');
    $path = PlaceFile::query()->find($id)->path();
    expect(is_file($path))->toBeTrue();
    $this->travel(4)->days();
    $this->artisan('places:tidy')->assertSuccessful();
    expect(is_file($path))->toBeFalse();
    ($this->piece)($id, 5, '56789')->assertNotFound();

    $this->actingAs(User::factory()->create());
    $this->get('/admin/addresses')->assertNotFound();
    ($this->start)('x')->assertNotFound();
});
