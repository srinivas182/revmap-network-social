<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Offers\OffersSamples;
use App\Modules\Offers\Round;
use App\Platform\Roles\CurrentRole;
use App\Platform\Samples\Cast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('public');
    Sleep::fake();
    ob_start();
    imagejpeg(imagecreatetruecolor(60, 40));
    $photo = (string) ob_get_clean();
    // One photo is gone. A drawing takes its place.
    Http::fake(['images.unsplash.com/photo-1616594039964*' => Http::response('', 404), 'images.unsplash.com/*' => Http::response($photo, 200, ['Content-Type' => 'image/jpeg'])]);
});

it('fills a test server once, and every login opens its first page', function (): void {
    config(['access.test_code' => true]);
    $this->artisan('platform:samples')->expectsOutputToContain('The code is always 123456')->assertSuccessful();
    $homes = DB::table('listings')->count();
    expect($homes)->toBe(45)->and(DB::table('search_homes')->count())->toBeGreaterThan(20)->and(DB::table('leads')->count())->toBeGreaterThan(20);
    $this->artisan('platform:samples')->expectsOutputToContain('here already')->assertSuccessful();
    expect(DB::table('listings')->count())->toBe($homes);

    // A deploy runs this each time. It adds nothing twice.
    $adverts = DB::table('adverts')->count();
    $this->artisan('platform:samples --update')->assertSuccessful();
    expect(DB::table('adverts')->count())->toBe($adverts)->and(DB::table('listings')->count())->toBe($homes);
    // One home has the Basic package, and its card shows the bonus for the people who share.
    $basic = DB::table('search_homes')->where('basic', true)->sole();
    expect(json_decode($basic->card, true))->toMatchArray(['address' => '12 Basic Check Road, Geelong VIC 3220', 'small' => true, 'agent' => null, 'guide' => true])->and(json_decode($basic->card, true)['bonus'])->toBeGreaterThan(100);

    // A tester always finds one offer to change, also after the time of the first one is over.
    $open = fn () => Round::query()->where('status', 'open')->whereHas('offers', fn ($offer) => $offer->whereHas('user', fn ($user) => $user->where('email', 'buyer@sample.test')))->sole();
    $first = $open();
    $first->update(['status' => 'stopped']);
    app(OffersSamples::class)->add();
    app(OffersSamples::class)->add();
    expect($open()->id)->not->toBe($first->id)->and($open()->ends_at->gt(now()->addDays(10)))->toBeTrue();

    foreach (Cast::logins() as $email) {
        $this->post('/login', ['email' => $email]);
        $this->post('/login/answer', ['answer' => '123456'])->assertRedirect('/dashboard');
        $this->followingRedirects()->get('/dashboard')->assertOk();
        $this->post('/sign-out');
        app()->forgetInstance(CurrentRole::class);
    }

    $this->get('/')->assertOk();
    expect(DB::table('listing_media')->where('status', 'ready')->count())->toBe(45 * 6)->and(DB::table('adverts')->where('status', 'live')->distinct()->count(DB::raw("postcode || '-' || spot")))->toBe(5 * 6 + 20 * 6)->and(DB::table('agent_profiles')->whereNotNull('photo')->count())->toBe(6 + 8);
    // None of them can open HQ.
    expect(User::query()->where('is_staff', true)->count())->toBe(0);
});

it('never fills a live server', function (): void {
    config(['app.env' => 'production']);
    $this->artisan('platform:samples')->assertFailed();
    $this->artisan('platform:samples --update')->assertSuccessful();
    expect(User::query()->count())->toBe(0);
});
