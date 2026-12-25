<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Ideas\Idea;
use App\Modules\Ideas\Step;
use App\Modules\Watchover\Catcher;
use App\Modules\Watchover\Contracts\FaultLog;
use App\Modules\Watchover\Fault;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Support\Scrub;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    foreach (['module.ideas', 'module.watchover'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->note = fn (string $words, string $address = '203.0.113.1') => $this->withServerVariables(['REMOTE_ADDR' => $address])->postJson('/watch', ['words' => $words, 'page' => 'https://sre.test/search?name=Jo', 'trace' => ['home-map.js:12 draw']]);
    // The same line each time, as in real code.
    $this->break = fn (string $words = 'The map has no key') => app(Catcher::class)->thrown(new RuntimeException($words));
});

it('takes personal details and keys out', function (string $text, string $clean): void {
    expect(Scrub::clean($text, ['Jo Citizen']))->toBe($clean);
})->with([
    ['Mail jo.c+1@example.test now', 'Mail [email] now'],
    ['Call 0412 345 678 or +61 3 5200 1234', 'Call [number] or [number]'],
    ['Key (email)=(jo@example.test) already exists.', 'Key (email)=([value]) already exists.'],
    ['Authorization: Bearer abc123def456', 'Authorization: Bearer [secret]'],
    ['/visit/a8Fk29dKe03Lm29dKe03Xy77Qp12Zz90 is open', '/visit/[secret] is open'],
    ['From 203.0.113.7 today', 'From [address] today'],
    ['Jo Citizen said that Jo likes jokes', '[name] said that [name] likes jokes'],
    ['The price is $1,250,000 for 4 beds on line 128', 'The price is $1,250,000 for 4 beds on line 128'],
]);

it('puts a fault of the server on the list once, without what people typed', function (): void {
    Route::get('/broken/{id}', fn () => DB::transaction(fn () => DB::select("select * from nowhere where email = 'jo@example.test' and id = ?", [4711])))->middleware('web');
    $this->actingAs(User::factory()->create())->get('/broken/1')->assertStatus(500);
    $this->get('/broken/2')->assertStatus(500);
    $fault = Fault::query()->sole();
    $idea = Idea::query()->sole();
    expect($fault->times)->toBe(2)->and($fault->page)->toBe('/broken/{id}')->and($fault->idea_id)->toBe($idea->id)->and($idea->kind)->toBe('fault')->and($idea->user_id)->toBeNull()->and($idea->level)->toBe('medium');
    expect(json_encode([$fault, $idea]))->not->toContain('jo@example.test')->not->toContain('4711');
    $this->actingAs(staff())->get("/admin/ideas/{$idea->id}")->assertInertia(fn ($page) => $page->where('idea.who', 'Our monitor')->where('log.0.times', 2)->has('log.0.days', 14));
    // A missing page is no fault.
    $this->get('/not-here')->assertNotFound();
    expect(Fault::query()->count())->toBe(1);
});

it('opens a fixed fault again when it comes back', function (): void {
    ($this->break)();
    $idea = Idea::query()->sole();
    $idea->update(['step' => 'checking', 'shipped_at' => now(), 'ship' => ['version' => 'a', 'words' => 'Fixed', 'page' => null, 'sees' => null, 'mark' => 'x', 'fails' => 0, 'by' => 'test']]);
    // A page that was still open.
    $this->travel(5)->minutes();
    ($this->break)();
    expect($idea->refresh()->step)->toBe(Step::Checking);
    $this->travel(10)->minutes();
    ($this->break)();
    expect($idea->refresh()->step)->toBe(Step::Building)->and($idea->back_why)->toContain('saw it again');
});

it('believes a browser only when more people say it', function (): void {
    foreach (['203.0.113.1', '203.0.113.1', '203.0.113.2'] as $address) {
        ($this->note)('Cannot read length of undefined', $address)->assertOk();
    }

    expect(Idea::query()->count())->toBe(0)->and(Fault::query()->sole()->times)->toBe(3);
    ($this->note)('Cannot read length of undefined', '203.0.113.3');
    $fault = Fault::query()->sole();
    expect(Idea::query()->sole()->title)->toBe('Cannot read length of undefined')->and($fault->page)->toBe('/search')->and($fault->place)->toBe('browser');
    ($this->note)('', '203.0.113.3')->assertUnprocessable();
});

it('puts a page on the list only when it is slow often', function (): void {
    $request = Request::create('/search');
    $route = Route::getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);
    app()->instance('request', $request);
    $serve = fn (int $times, int $milliseconds) => array_map(fn () => app(Catcher::class)->served($request, $milliseconds), range(1, $times));
    $serve(4, 4200);
    $serve(3, 200);
    expect(Idea::query()->count())->toBe(0);
    $serve(1, 4200);
    expect(Idea::query()->sole()->title)->toBe('Slow page: /search')->and(Fault::query()->sole()->times)->toBe(5);
});

it('finds what went wrong on a page around the time someone told us', function (): void {
    ($this->note)('The list is empty');
    $log = app(FaultLog::class);
    expect($log->near('/search', now()->toImmutable()))->toHaveCount(1)->and($log->near('/search', now()->subDay()->toImmutable()))->toBe([])->and($log->near('/login', now()->toImmutable()))->toBe([]);
});

it('counts a storm without a storm of work, and does nothing when it is off', function (): void {
    foreach (range(1, 60) as $_) {
        ($this->break)();
    }

    expect(Fault::query()->sole()->times)->toBe(20);
    $this->travel(2)->minutes();
    ($this->break)();
    expect(Fault::query()->sole()->times)->toBe(61);
    app(Features::class)->change('module.watchover', Audience::Off, 'test');
    ($this->break)('Something else');
    ($this->note)('Not kept')->assertNotFound();
    expect(Fault::query()->count())->toBe(1);
});
