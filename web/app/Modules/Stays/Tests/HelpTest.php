<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use App\Modules\Stays\Numbers;
use App\Modules\Stays\Stay;
use App\Modules\Stays\StayWords;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00', 'Australia/Sydney'));
    Mail::fake();
    app(Features::class)->change('module.stays', Audience::Everyone, 'test');
    app(Features::class)->change('search.plain-words', Audience::Everyone, 'test');
    $this->emily = User::factory()->create(['name' => 'Emily Stone']);
    app(Memberships::class)->join($this->emily, Role::Host);
    $this->stay = Stay::query()->create(['user_id' => $this->emily->id, 'slug' => 'cliff', 'status' => 'live', 'live_at' => '2026-12-01', 'title' => 'Cliff house', 'kind' => 'House', 'street_number' => '12', 'street' => 'Secret Street', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'guests' => 8, 'bedrooms' => 3, 'beds' => 5, 'features' => ['Pool', 'Wifi'], 'prices' => ['1' => 300], 'arrive' => '15:00', 'leave' => '10:00']);
});

it('understands plain words the same way every time', function (string $typed, array $query, array $left): void {
    $read = app(StayWords::class)->read($typed);
    expect($read['query'])->toEqual($query)->and($read['left'])->toBe($left);
})->with([
    ['Beach house for 8 with a dog, last weekend of January', ['guests' => 8, 'has' => ['Pets allowed', 'Beach access'], 'kind' => 'House', 'arrive' => '2027-01-29', 'leave' => '2027-01-31'], []],
    ['cabin with a log fire for two under $250 a night, 3 nights from 12 june', ['guests' => 2, 'has' => ['Open fireplace'], 'kind' => 'Cabin', 'most' => 250, 'arrive' => '2027-06-12', 'leave' => '2027-06-15'], []],
    ['15 to 18 jan, sleeps 6, 3 bedrooms, pool', ['guests' => 6, 'rooms' => 3, 'has' => ['Pool'], 'arrive' => '2027-01-15', 'leave' => '2027-01-18'], []],
    ['28 dec to 3 jan romantic cottage with a zorb', ['guests' => 2, 'kind' => 'Cottage', 'arrive' => '2027-12-28', 'leave' => '2028-01-03'], ['zorb']],
    // The last Monday of January 2027 is the 25th, and the one of this week's Monday is the 4th.
    ['Beach house for 8 with a dog, last monday of January', ['guests' => 8, 'has' => ['Pets allowed', 'Beach access'], 'kind' => 'House', 'arrive' => '2027-01-25', 'leave' => '2027-01-27'], []],
    ['first friday in january, 3 nights', ['arrive' => '2028-01-07', 'leave' => '2028-01-10'], []],
    ['cabin from next friday for 2', ['guests' => 2, 'kind' => 'Cabin', 'arrive' => '2027-01-08', 'leave' => '2027-01-10'], []],
    ['house on monday', ['kind' => 'House', 'arrive' => '2027-01-04', 'leave' => '2027-01-06'], []],
    ['first weekend of march, spa', ['has' => ['Hot tub'], 'arrive' => '2027-03-05', 'leave' => '2027-03-07'], []],
]);

it('leads to the normal search and says what it could not use', function (): void {
    $this->post('/stays/words', ['words' => 'house for 8 with a zorb'])->assertRedirect('/stays?guests=8&kind=House');
    $this->get('/stays?guests=8&kind=House')->assertInertia(fn ($page) => $page->where('heard.left', ['zorb'])->where('count', 1));
    // Days from the boxes stay, and words that name other days win.
    $boxes = ['arrive' => '2027-02-10', 'leave' => '2027-02-12', 'guests' => 4];
    $this->post('/stays/words', ['words' => 'house', ...$boxes])->assertRedirect('/stays?kind=House&arrive=2027-02-10&leave=2027-02-12&guests=4');
    $this->post('/stays/words', ['words' => 'house for 6, 1 to 3 march', ...$boxes])->assertRedirect('/stays?guests=6&kind=House&arrive=2027-03-01&leave=2027-03-03');
    app(Features::class)->change('search.plain-words', Audience::Off, 'test');
    $this->post('/stays/words', ['words' => 'house'])->assertNotFound();
});

it('starts a text without AI, and only for the owner', function (): void {
    $this->actingAs($this->emily)->postJson("/host/stays/{$this->stay->id}/draft", ['guests' => 4])->assertOk()->assertJsonPath('byAi', false)->assertJsonPath('headline', 'House with pool in Torquay')->assertJsonMissing(['Secret Street']);
    expect($this->stay->refresh()->guests)->toBe(8);
    $other = User::factory()->create();
    app(Memberships::class)->join($other, Role::Host);
    $this->actingAs($other)->postJson("/host/stays/{$this->stay->id}/draft")->assertNotFound();
});

it('shows real numbers and writes once a month', function (): void {
    DB::table('stay_days')->insert([['stay_id' => $this->stay->id, 'day' => '2026-12-20', 'seen' => 40, 'went' => 6], ['stay_id' => $this->stay->id, 'day' => '2027-01-01', 'seen' => 2, 'went' => 1]]);
    $this->actingAs($this->emily)->get('/host/numbers')->assertOk()->assertInertia(fn ($page) => $page->component('stays/numbers')->where('now.seen', 42)->where('now.went', 7)->has('days', 30)->has('homes', 1)->has('homes.0.tips', 3));
    expect(app(Numbers::class)->send())->toBe(1)->and(app(Numbers::class)->send())->toBe(1)
        ->and(DB::table('alerts')->where('user_id', $this->emily->id)->where('title', 'Your stays in December')->count())->toBe(1);
});

it('lets an owner in when HQ closed stays, and brings everything back', function (): void {
    app(Features::class)->change('module.stays', Audience::Off, 'test');
    $this->actingAs($this->emily)->get('/dashboard')->assertRedirect('/profile')->assertSessionHas('message', 'Stays are closed for now. Everything of yours is kept.');
    $this->get('/profile')->assertOk();
    $this->get('/host')->assertNotFound();
    $this->get('/stays/cliff')->assertNotFound();
    app(Features::class)->change('module.stays', Audience::Everyone, 'test');
    $this->get('/dashboard')->assertRedirect('/host');
    $this->get('/host')->assertOk();
    $this->get('/stays/cliff')->assertOk();
});

it('shows other homes of the owner, and homes near by only when this one cannot be had', function (): void {
    $make = fn (User $owner, string $slug): Stay => Stay::query()->create([...$this->stay->only(['status', 'live_at', 'kind', 'street_number', 'street', 'suburb', 'state', 'postcode', 'guests', 'bedrooms', 'beds', 'features', 'prices', 'arrive', 'leave']), 'user_id' => $owner->id, 'slug' => $slug, 'title' => $slug]);
    $other = User::factory()->create();
    $make($this->emily, 'hers');
    $make($other, 'rival');
    $this->mock(PlaceFinder::class, function ($places): void {
        $places->shouldReceive('slug')->andReturn('torquay-vic-3228');
        $places->shouldReceive('named')->andReturn(['torquay-vic-3228' => new Suburb('torquay-vic-3228', 'Torquay', 'VIC', '3228', -38.33, 144.32)]);
    })->shouldIgnoreMissing();
    $days = '/stays/cliff?arrive=2027-03-05&leave=2027-03-07&guests=2';
    $this->get($days)->assertInertia(fn ($page) => $page->where('others.isFree', false)->has('others.stays', 1)->where('others.stays.0.slug', 'hers'));
    DB::table('stay_blocks')->insert(['stay_id' => $this->stay->id, 'starts' => '2027-03-04', 'ends' => '2027-03-08', 'created_at' => now()]);
    $this->get($days)->assertInertia(fn ($page) => $page->where('others.isFree', true)->where('isFree', false)->where('others.stays', fn ($stays): bool => collect($stays)->pluck('slug')->sort()->values()->all() === ['hers', 'rival']));
});
