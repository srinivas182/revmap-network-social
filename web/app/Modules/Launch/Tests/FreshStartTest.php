<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Launch\FreshStart;
use App\Platform\Audit\Audit;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Mail::fake();
    Sleep::fake();
    Storage::fake('public');
    Storage::fake('local');
    Http::fake(['images.unsplash.com/*' => Http::response('', 404)]);
});

/** A new table is cleared on opening day, unless someone writes it on the list of what stays. */
const CLEARED = 239;

it('asks for a decision about each new table', function (): void {
    expect(array_diff(FreshStart::KEEP, FreshStart::tables()))->toBe([])
        ->and(count(array_diff(FreshStart::tables(), FreshStart::KEEP)))->toBe(CLEARED, 'A table came or went. When the SRE team sets it up, add it to FreshStart::KEEP. Then change this number.');
});

it('takes away people and homes, and keeps every setting', function (): void {
    array_map(Storage::fake(...), ['media', 'local', 'public']);
    Storage::disk('media')->put('listings/a-m.webp', 'x');
    Storage::disk('media')->put('banners/b-m.webp', 'x');
    Storage::disk('local')->put('offers/id', 'x');
    $boss = staff();
    $this->artisan('platform:samples')->assertSuccessful();
    app(Settings::class)->set('leads.late-hours', 7, 'Agents asked for it');
    // A member who did something that the log keeps, as everyone does on a real site.
    $agent = User::query()->where('email', 'agent@sample.test')->sole();
    $this->actingAs($agent);
    app(Audit::class)->record('test.did-something', 'user:'.$agent->id);
    $kept = fn (): array => array_map(fn (string $table): int => DB::table($table)->count(), ['settings', 'feature_switches', 'products', 'product_prices', 'reward_rules', 'place_suburbs']);
    $before = $kept();

    $this->artisan('platform:fresh-start')->expectsQuestion('Type CLEAR PEOPLE AND HOMES to go on', 'yes')->assertFailed();
    expect(User::query()->count())->toBeGreaterThan(10);

    $this->artisan('platform:fresh-start')->expectsQuestion('Type CLEAR PEOPLE AND HOMES to go on', 'CLEAR PEOPLE AND HOMES')->assertSuccessful();
    expect(Storage::disk('media')->allFiles())->toBe(['banners/b-m.webp'])->and(Storage::disk('local')->exists('offers/id'))->toBeFalse();
    expect(User::query()->where('email', 'not like', '%@closed.invalid')->pluck('id')->all())->toBe([$boss->id])->and($agent->fresh()?->name)->toBe('Someone who left')
        ->and(User::query()->where('email', 'like', '%@sample.test')->exists())->toBeFalse()->and($kept())->toBe($before)
        ->and(app(Settings::class)->get('leads.late-hours'))->toBe(7)->and(app(Features::class)->audience('module.offers'))->toBe(Audience::Everyone);

    foreach (['listings', 'leads', 'bookings', 'agencies', 'adverts', 'ledger_lines', 'offers', 'groups', 'memberships', 'search_homes'] as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }

    $this->get('/')->assertOk();
    $this->actingAs($boss)->get('/admin/launch')->assertOk();

    // A test server can be filled again after it.
    $this->artisan('platform:samples')->assertSuccessful();
    expect(User::query()->where('email', 'agent@sample.test')->exists())->toBeTrue();
});
