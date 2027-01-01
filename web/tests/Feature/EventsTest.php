<?php

declare(strict_types=1);

use App\Platform\Events\DeliverEvent;
use App\Platform\Events\EventRecorder;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Modules\Receiver\CountSales;
use Tests\Fixtures\Modules\Sender\HomeSold;

beforeEach(function (): void {
    $this->app->instance(ModuleRegistry::class, new ModuleRegistry(base_path('tests/Fixtures/Modules'), 'Tests\\Fixtures\\Modules'));
    // The first test of a run builds the tables, and that may have read the switches of the real modules.
    $this->app->forgetInstance(Features::class);
    CountSales::$homes = [];
    CountSales::$broken = false;
    Queue::fake();
});

function deliver(): void
{
    app()->call([Queue::pushed(DeliverEvent::class)->last(), 'handle']);
}

it('tells a module that is on, once', function (): void {
    app(Features::class)->change('module.receiver', Audience::Everyone, 'Test');
    app(EventRecorder::class)->record(new HomeSold(7));

    deliver();
    deliver();

    expect(CountSales::$homes)->toBe([7]);
    $this->assertDatabaseHas('event_deliveries', ['status' => 'done']);
});

it('does not leave it to the queue while a person waits for it', function (): void {
    app(Features::class)->change('module.receiver', Audience::Everyone, 'Test');
    app(EventRecorder::class)->record(new HomeSold(7));
    app(EventRecorder::class)->now(HomeSold::name(), 'home', 8);
    expect(CountSales::$homes)->toBe([]);
    app(EventRecorder::class)->now(HomeSold::name(), 'home', 7);
    // The queue comes later, and finds that it is done.
    deliver();

    expect(CountSales::$homes)->toBe([7]);
});

it('leaves out a module that is off', function (): void {
    app(EventRecorder::class)->record(new HomeSold(7));
    deliver();

    expect(CountSales::$homes)->toBe([]);
    $this->assertDatabaseHas('event_deliveries', ['status' => 'skipped']);
});

it('undoes the event when the change is undone', function (): void {
    rescue(fn () => DB::transaction(function (): void {
        app(EventRecorder::class)->record(new HomeSold(7));
        throw new RuntimeException('Change failed');
    }), report: false);

    expect(RecordedEvent::query()->count())->toBe(0);
});

it('can try again after a listener fails', function (): void {
    app(Features::class)->change('module.receiver', Audience::Everyone, 'Test');
    app(EventRecorder::class)->record(new HomeSold(9));

    CountSales::$broken = true;
    expect(fn () => deliver())->toThrow(RuntimeException::class);
    Queue::pushed(DeliverEvent::class)->last()->failed(new RuntimeException('Broken on purpose'));
    $this->assertDatabaseHas('event_deliveries', ['status' => 'failed', 'error' => 'Broken on purpose']);

    CountSales::$broken = false;
    deliver();
    expect(CountSales::$homes)->toBe([9]);
});

it('sends failed news about money once more, and no other news', function (): void {
    app(Features::class)->change('module.receiver', Audience::Everyone, 'Test');
    $money = app(EventRecorder::class)->record(new HomeSold(7));
    $other = app(EventRecorder::class)->record(new HomeSold(8));
    DB::table('event_log')->where('id', $money->id)->update(['name' => 'billing.received']);
    DB::table('event_deliveries')->update(['status' => 'failed', 'finished_at' => now()->subHour()]);
    $before = Queue::pushed(DeliverEvent::class)->count();
    $this->artisan('events:try-again')->assertSuccessful();
    $this->artisan('events:try-again')->assertSuccessful();

    expect(Queue::pushed(DeliverEvent::class)->count())->toBe($before + 1);
    $this->assertDatabaseHas('event_deliveries', ['event_id' => $money->id, 'status' => 'waiting']);
    $this->assertDatabaseHas('event_deliveries', ['event_id' => $other->id, 'status' => 'failed']);
});
