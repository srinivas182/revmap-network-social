<?php

declare(strict_types=1);

use App\Modules\Messages\LetterMail;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use App\Modules\Regions\Region;
use App\Modules\Regions\Waiting;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    app(Features::class)->change('regions.waiting', Audience::Everyone, 'test');
    $places = Mockery::mock(PlaceFinder::class);
    $all = ['ballarat-vic-3350' => new Suburb('ballarat-vic-3350', 'Ballarat', 'VIC', '3350', -37.5, 143.8), 'lara-vic-3212' => new Suburb('lara-vic-3212', 'Lara', 'VIC', '3212', -38.0, 144.4)];
    $places->shouldReceive('named')->andReturnUsing(fn (array $slugs): array => array_intersect_key($all, array_flip($slugs)));
    app()->instance(PlaceFinder::class, $places);
    $this->region = fn (string $name, array $codes, bool $open): Region => Region::query()->create(['name' => $name, 'state' => 'VIC', 'postcodes' => $codes, 'goals' => ['agencies' => 1, 'homes' => 1, 'buyers' => 1, 'adverts' => 1], 'opened_at' => $open ? now() : null]);
    $this->wait = fn (array $with = []) => $this->post('/waiting', ['suburb' => 'ballarat-vic-3350', 'email' => 'Ben@example.test', 'what' => 'buy', 'agree' => true, ...$with]);
});

it('keeps an email once for a suburb, encrypted, and only after a yes', function (): void {
    ($this->wait)(['agree' => false])->assertSessionHasErrors('agree');
    ($this->wait)(['suburb' => 'nowhere'])->assertSessionHasErrors(['suburb' => 'Choose a suburb from the list.']);
    ($this->wait)()->assertRedirect('/waiting');
    ($this->wait)(['email' => 'ben@example.test'])->assertRedirect('/waiting');
    expect(Waiting::query()->count())->toBe(1)->and((string) DB::table('region_waiting')->value('email'))->not->toContain('ben');
    $this->withSession(['waits' => 'Ballarat, VIC 3350'])->get('/waiting')->assertInertia(fn ($page) => $page->component('regions/waiting')->where('done', 'Ballarat, VIC 3350'));
});

it('says at once when we are open there already', function (): void {
    ($this->region)('Geelong', ['3212'], true);
    ($this->wait)(['suburb' => 'lara-vic-3212'])->assertRedirect('/search');
    $this->get('/waiting?suburb=lara-vic-3212')->assertInertia(fn ($page) => $page->where('isOpen', true));
    expect(Waiting::query()->count())->toBe(0);
});

it('writes once when the region opens, and forgets the address after a month', function (): void {
    ($this->wait)();
    ($this->wait)(['email' => 'ann@example.test', 'what' => 'agent']);
    $this->artisan('regions:tell');
    Mail::assertNothingQueued();
    $region = ($this->region)('Ballarat', ['3350'], false);
    $this->actingAs(staff())->get('/admin/regions')->assertInertia(fn ($page) => $page->where('waiting.total', 2)->where('waiting.what.agent', 1)->where('waiting.suburbs.0.label', 'Ballarat, VIC'));
    $this->post("/admin/regions/{$region->id}/open", ['reason' => 'Ready'])->assertSessionHas('message', 'Ballarat is open. 2 people who waited hear of it in the next hours.');
    $this->artisan('regions:tell');
    $this->artisan('regions:tell');
    Mail::assertQueuedCount(2);
    expect(Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ann@example.test'))->sole()->letter->button)->toBe('Join as an agent');
    $this->travel(31)->days();
    $this->artisan('regions:tell');
    expect(Waiting::query()->count())->toBe(0);
});

it('forgets someone who asks for it', function (): void {
    ($this->wait)();
    $token = Waiting::query()->sole()->token;
    $this->get("/waiting/stop/{$token}")->assertInertia(fn ($page) => $page->where('suburb', 'Ballarat'));
    expect(Waiting::query()->count())->toBe(1);
    $this->post("/waiting/stop/{$token}")->assertRedirect("/waiting/stop/{$token}");
    $this->get("/waiting/stop/{$token}")->assertInertia(fn ($page) => $page->where('suburb', null));
});
