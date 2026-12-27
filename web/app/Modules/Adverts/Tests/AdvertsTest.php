<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Adverts\Advert;
use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Adverts\Spot;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->add = fn (int $spot, string $category, array $more = []): Advert => Advert::query()->create(['spot' => $spot, 'postcode' => '3220', 'category' => $category, 'business' => "{$category} {$spot}", 'title' => 'Hello', 'website' => 'https://shop.example.test/', 'status' => 'live', 'starts_on' => today()->subDays(5), 'ends_on' => today()->addDays(5), ...$more]);
});

it('fills every spot it can, with one kind of business once on a page', function (): void {
    ($this->add)(1, 'Moving');
    ($this->add)(2, 'Moving');
    ($this->add)(2, 'Cleaning');
    ($this->add)(3, 'Cleaning');
    ($this->add)(3, 'Painting');
    ($this->add)(4, 'Solar', ['postcode' => '3000']);

    foreach (range(1, 15) as $ignored) {
        $page = app(AdvertSpots::class)->forPage('3220');
        expect(array_keys($page))->toEqualCanonicalizing([1, 2, 3])->and(array_unique(array_column($page, 'category')))->toHaveCount(3);
    }
});

it('gives each advertiser of a spot a turn', function (): void {
    foreach (['Moving', 'Cleaning', 'Painting'] as $kind) {
        ($this->add)(1, $kind);
    }

    $seen = array_map(fn (): string => app(AdvertSpots::class)->forPage('3220')[1]['category'], range(1, 60));
    expect(array_unique($seen))->toHaveCount(3);
});

it('leaves out adverts that wait, ended or are paused, and gives the days back', function (): void {
    ($this->add)(1, 'Moving', ['status' => 'waiting']);
    ($this->add)(2, 'Cleaning', ['ends_on' => today()->subDay()]);
    $live = ($this->add)(3, 'Painting');
    $ends = $live->ends_on;
    expect(array_keys(app(AdvertSpots::class)->forPage('3220')))->toBe([3]);

    $this->actingAs(staff());
    $this->post('/admin/adverts/pauses', ['spot' => 3, 'postcode' => null, 'reason' => 'A complaint'])->assertSessionHasNoErrors();
    expect(app(AdvertSpots::class)->forPage('3220'))->toBe([]);
    $this->travel(2)->days();
    $this->delete('/admin/adverts/pauses/'.DB::table('advert_pauses')->value('id'));
    expect($live->refresh()->ends_on->toDateString())->toBe($ends->addDays(3)->toDateString());

    $this->put("/admin/adverts/{$live->id}/pause", ['on' => true]);
    expect(app(AdvertSpots::class)->forPage('3220'))->toBe([]);
    $this->put("/admin/adverts/{$live->id}/pause", ['on' => false]);
    expect(array_keys(app(AdvertSpots::class)->forPage('3220')))->toBe([3]);
});

it('counts what people do, and opens only the address we hold', function (): void {
    $one = ($this->add)(1, 'Moving');
    $this->postJson('/adverts/seen', ['ids' => [$one->id, 999]])->assertNoContent();
    $this->postJson('/adverts/seen', ['ids' => [$one->id]]);
    $this->postJson('/adverts/seen', ['ids' => [$one->id], 'clicked' => true]);
    $this->get("/adverts/{$one->id}/go?to=https://evil.example.test")->assertRedirect('https://shop.example.test/');
    $this->assertDatabaseHas('advert_days', ['advert_id' => $one->id, 'views' => 2, 'clicks' => 1, 'visits' => 1]);
});

it('checks a new advert, and lets three share a spot', function (): void {
    $this->actingAs(staff());
    $good = ['spot' => 1, 'postcode' => '3220', 'category' => 'Moving', 'business' => 'Sample Movers', 'title' => 'We carry it all', 'phone' => '03 5200 0000', 'starts_on' => today()->addDay()->toDateString(), 'ends_on' => today()->addDays(30)->toDateString()];
    $this->post('/admin/adverts', [...$good, 'phone' => ''])->assertSessionHasErrors('website');
    $this->post('/admin/adverts', [...$good, 'category' => 'Plumbing'])->assertSessionHasErrors('licence');
    $this->post('/admin/adverts', [...$good, 'category' => 'Real estate'])->assertSessionHasErrors('category');
    // A list where a word belongs is refused like any other wrong answer, and never an error page.
    $this->post('/admin/adverts', [...$good, 'category' => ['Plumbing']])->assertSessionHasErrors('category');
    $this->post('/admin/adverts', [...$good, 'website' => 'javascript:alert(1)'])->assertSessionHasErrors('website');

    foreach (range(1, 3) as $ignored) {
        $this->post('/admin/adverts', $good)->assertSessionHasNoErrors();
    }

    $this->post('/admin/adverts', $good)->assertSessionHasErrors('spot');
    $this->get('/admin/adverts')->assertOk();
    $this->actingAs(User::factory()->create())->get('/admin/adverts')->assertNotFound();
});

it('keeps the photo places for pictures, and gives them their own price', function (): void {
    expect(Spot::PageEnd->isStrip())->toBeTrue()->and(Spot::PhotoList->isStrip())->toBeFalse()->and(Spot::LastPhoto->isStrip())->toBeFalse();
    ($this->add)(5, 'Cleaning');
    ($this->add)(6, 'Furniture');
    expect(array_keys(app(AdvertSpots::class)->forPage('3220')))->toEqualCanonicalizing([5, 6]);

    // Places sold before keep their row, and the two new ones come without a price.
    DB::table('products')->insert(['kind' => 'advert', 'name' => 'Under the photos', 'position' => 101, 'is_on' => true, 'rule' => json_encode(['days' => 30, 'spot' => 1]), 'created_at' => now(), 'updated_at' => now()]);
    $move = require base_path('app/Modules/Billing/Database/Migrations/2027_07_01_090000_add_photo_adverts.php');
    $move->up();
    $move->up();
    expect(DB::table('products')->where('kind', 'advert')->orderBy('position')->pluck('is_on', 'name')->all())->toBe(['End of the page' => true, 'In the photo list' => false, 'After the last photo' => false]);
});
