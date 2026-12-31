<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Adverts\Banner;
use App\Modules\Adverts\Contracts\SiteBanners;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->form = fn (array $more = []): array => [...['business' => 'Check Electric', 'title' => 'Need an electrician? Call today', 'link' => 'https://electric.example.com/offer?x=1', 'places' => ['search', 'middle'], 'is_on' => 1, 'picture' => UploadedFile::fake()->image('wide.png', 1200, 300)], ...$more];
    $this->add = fn (array $more = []): Banner => Banner::query()->create([...['business' => 'Check', 'title' => 'Hello', 'link' => 'https://shop.example.com/', 'places' => ['search'], 'picture' => ['place' => 'public', 'path' => 'banners/1/a', 'width' => 1200, 'height' => 300]], ...$more]);
});

it('lets HQ add, change, order, switch off and delete a banner', function (): void {
    $this->actingAs(staff())->post('/admin/adverts/banners', ($this->form)())->assertSessionHasNoErrors();
    $one = Banner::query()->sole();
    expect($one)->places->toBe(['search', 'middle'])->state()->toBe('live')->and($one->picture['width'])->toBeGreaterThan(400);
    // The picture opens for everyone.
    $this->get(app(SiteBanners::class)->forSearch()[0]['picture'])->assertOk()->assertHeader('Content-Type', 'image/webp');

    $this->post("/admin/adverts/banners/{$one->id}", ($this->form)(['title' => 'New words', 'picture' => null, 'places' => ['side']]))->assertSessionHasNoErrors();
    expect($one->refresh())->title->toBe('New words')->places->toBe(['side'])->and($one->picture)->not->toBeNull();

    $two = ($this->add)(['position' => 2]);
    $this->put("/admin/adverts/banners/{$two->id}/move", ['up' => true]);
    expect(Banner::query()->orderBy('position')->pluck('id')->all())->toBe([$two->id, $one->id]);
    $this->put("/admin/adverts/banners/{$two->id}/move", ['up' => true])->assertSessionHasNoErrors();
    expect(Banner::query()->orderBy('position')->pluck('id')->all())->toBe([$two->id, $one->id]);

    $this->put("/admin/adverts/banners/{$one->id}/on", ['on' => false]);
    expect($one->refresh()->state())->toBe('off')->and(app(SiteBanners::class)->forHome())->toBe([]);
    $this->delete("/admin/adverts/banners/{$one->id}");
    $this->get('/admin/adverts/banners')->assertInertia(fn ($page) => $page->component('adverts/banners')->has('banners', 1));
});

it('refuses what cannot be right', function (array $with, string $field): void {
    $with = array_map(fn (mixed $one): mixed => $one instanceof Closure ? $one() : $one, $with);
    $this->actingAs(staff())->post('/admin/adverts/banners', ($this->form)($with))->assertSessionHasErrors($field);
    expect(Banner::query()->count())->toBe(0);
})->with([
    'script' => [['link' => 'javascript:alert(1)'], 'link'], 'file' => [['link' => 'file:///etc/passwd'], 'link'], 'inside' => [['link' => 'http://localhost/admin'], 'link'], 'no place' => [['places' => []], 'places'], 'other place' => [['places' => ['roof']], 'places.0'],
    'no picture' => [['picture' => null], 'picture'], 'pdf' => [['picture' => fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], 'picture'], 'days' => [['starts_on' => '2027-05-02', 'ends_on' => '2027-05-01'], 'ends_on'],
]);

it('shows a banner only on its days, the first one first, and three in a search', function (): void {
    ($this->add)(['starts_on' => today()->addDay()]);
    ($this->add)(['ends_on' => today()->subDay()]);
    ($this->add)(['picture' => null]);
    $all = array_map(fn (int $at): int => ($this->add)(['position' => 9 - $at, 'places' => ['search', 'floor'], 'starts_on' => today(), 'ends_on' => today()])->id, range(1, 4));
    expect(array_column(app(SiteBanners::class)->forSearch(), 'id'))->toBe([$all[3], $all[2], $all[1]])->and(app(SiteBanners::class)->forHome())->toHaveKeys(['floor'])->toHaveCount(1);
    app(Features::class)->change('search.site', Audience::Everyone, 'test');
    expect($this->get('/search?market=buy')->assertOk()->inertiaProps('banners'))->toHaveCount(3);
});

it('counts what people do, and opens only the address we hold', function (): void {
    $one = ($this->add)();
    $off = ($this->add)(['is_on' => false]);
    $this->postJson('/banners/seen', ['ids' => [$one->id, $off->id]])->assertNoContent();
    $this->get("/banners/{$one->id}/go?to=https://bad.example")->assertRedirect('https://shop.example.com/');
    $this->get("/banners/{$off->id}/go")->assertNotFound();
    expect(DB::table('banner_days')->get(['banner_id', 'views', 'clicks'])->map(fn ($row) => (array) $row)->all())->toBe([['banner_id' => $one->id, 'views' => 1, 'clicks' => 1]]);
});

it('is only for the people at SRE who look after adverts', function (): void {
    $this->actingAs(User::factory()->create())->get('/admin/adverts/banners')->assertNotFound();
});
