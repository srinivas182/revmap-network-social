<?php

declare(strict_types=1);

namespace App\Platform\Events;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Hands one event to one listener, once. */
final class DeliverEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(
        public readonly string $eventId,
        public readonly string $module,
        public readonly string $listener,
    ) {
        // A busy CRM makes tens of thousands of these. On their own queue they never delay a sign-in code,
        // and the search goes first, so a new home is found while the rest still catches up.
        $this->onQueue($module === 'search' ? 'search' : 'events');
    }

    public function handle(ModuleRegistry $modules, Features $features): void
    {
        $module = $modules->all()[$this->module] ?? null;

        // The module was removed or switched off after the event was saved.
        if ($module === null || (! $module->isCore() && $features->audience($module->switchKey()) === Audience::Off)) {
            $this->mark('skipped');

            return;
        }

        DB::transaction(function (): void {
            $delivery = DB::table('event_deliveries')
                ->where(['event_id' => $this->eventId, 'listener' => $this->listener])
                ->lockForUpdate()
                ->first();

            if ($delivery === null || $delivery->status === 'done') {
                return;
            }

            app($this->listener)->handle(RecordedEvent::query()->findOrFail($this->eventId));

            $this->mark('done');
        });
    }

    public function failed(?Throwable $error): void
    {
        $this->mark('failed', $error === null ? null : mb_substr($error->getMessage(), 0, 500));
    }

    private function mark(string $status, ?string $error = null): void
    {
        DB::table('event_deliveries')
            ->where(['event_id' => $this->eventId, 'listener' => $this->listener])
            ->update(['status' => $status, 'error' => $error, 'finished_at' => now()]);
    }
}
