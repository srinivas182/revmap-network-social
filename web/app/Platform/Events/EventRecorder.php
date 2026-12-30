<?php

declare(strict_types=1);

namespace App\Platform\Events;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Saves an event in the same transaction as the change that caused it, then
 * tells each listener in the background. If the change is undone, so is the
 * event. If a listener fails, it is retried alone.
 */
final class EventRecorder
{
    public function __construct(private readonly ModuleRegistry $modules) {}

    public function record(DomainEvent $event): RecordedEvent
    {
        return DB::transaction(function () use ($event): RecordedEvent {
            $recorded = RecordedEvent::query()->create([
                'name' => $event::name(),
                'payload' => $event->payload(),
            ]);

            foreach ($this->modules->all() as $module) {
                foreach ($module->listeners()[$recorded->name] ?? [] as $listener) {
                    DB::table('event_deliveries')->insert([
                        'event_id' => $recorded->id,
                        'module' => $module->key(),
                        'listener' => $listener,
                        'status' => 'waiting',
                        'created_at' => now(),
                    ]);

                    DeliverEvent::dispatch($recorded->id, $module->key(), $listener)->afterCommit();
                }
            }

            return $recorded;
        });
    }

    /**
     * Someone waits for this on their screen, such as after a payment, so it is not left to the queue. Each listener
     * works once: the one in the queue finds that it is done. One that fails here is tried again there.
     */
    public function now(string $name, string $key, int $value): void
    {
        $waiting = DB::table('event_deliveries')->join('event_log', 'event_log.id', '=', 'event_id')->where(['event_log.name' => $name, 'event_deliveries.status' => 'waiting'])->where("event_log.payload->{$key}", $value)
            ->where('event_log.created_at', '>=', now()->subDay())->orderBy('event_deliveries.id')->get(['event_id', 'module', 'listener']);

        foreach ($waiting as $one) {
            rescue(fn () => app()->call([new DeliverEvent((string) $one->event_id, (string) $one->module, (string) $one->listener), 'handle']));
        }
    }
}
