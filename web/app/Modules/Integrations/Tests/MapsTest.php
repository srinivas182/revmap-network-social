<?php

declare(strict_types=1);

use App\Modules\Integrations\Contracts\MapSource;
use App\Modules\Integrations\Integration;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->actingAs(staff());
    $this->on = function (string $service, array $keys = []): void {
        $this->put("/admin/integrations/{$service}", $keys)->assertSessionHasNoErrors();
        $this->post("/admin/integrations/{$service}/test");
        $this->put("/admin/integrations/{$service}/switch", ['on' => true])->assertSessionHasNoErrors();
    };
});

it('shows one map at a time, and OpenStreetMap needs no key', function (): void {
    Http::fake(['*' => Http::response(['layers' => []])]);
    expect(app(MapSource::class)->current())->toBeNull();

    ($this->on)('openstreetmap');
    expect(app(MapSource::class)->current()['host'])->toBe('https://tiles.openfreemap.org');

    ($this->on)('maptiler', ['api_key' => 'abcDEF1234567890', 'style' => 'streets-v2']);
    expect(app(MapSource::class)->current()['style'])->toBe('https://api.maptiler.com/maps/streets-v2/style.json?key=abcDEF1234567890')
        ->and(Integration::query()->where('is_on', true)->pluck('service')->all())->toBe(['maptiler']);
});

it('asks Google for one pass and uses it for everyone', function (): void {
    Http::fake(['tile.googleapis.com/*' => Http::response(['session' => 'PASS', 'expiry' => (string) now()->addDays(14)->timestamp])]);
    ($this->on)('google-maps', ['api_key' => 'AIza'.str_repeat('x', 35)]);
    app(MapSource::class)->current();
    $map = app(MapSource::class)->current();
    expect($map['style']['sources']['google']['tiles'][0])->toContain('session=PASS')->and($map['google'])->toStartWith('session=PASS');
    // One for the test button, one for all visitors.
    Http::assertSentCount(2);
});

it('shows no map when Google refuses, and never a broken page', function (): void {
    Integration::query()->create(['service' => 'google-maps', 'credentials' => ['api_key' => 'x'], 'is_on' => true]);
    Http::fake(['*' => Http::response(status: 403)]);
    expect(app(MapSource::class)->current())->toBeNull();
});

it('takes data files only from official places', function (): void {
    $this->put('/admin/integrations/school-zones', ['address' => 'https://evil.example.test/zones.zip', 'year' => '2027'])->assertSessionHasErrors('address');
    $this->put('/admin/integrations/school-zones', ['address' => 'https://gov.au.example.test/zones.zip', 'year' => '2027'])->assertSessionHasErrors('address');
    $this->put('/admin/integrations/school-zones', ['address' => 'https://www.education.vic.gov.au/zones.zip', 'year' => '2027'])->assertSessionHasNoErrors();
});
