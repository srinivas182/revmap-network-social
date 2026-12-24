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
}
