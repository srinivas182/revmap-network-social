<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Platform\Events\RecordedEvent;
use App\Platform\Support\SafeFiles;

/** The brief stays with the agent as a number. The name, the answers and the paper go. */
final readonly class OnAccountErased
{
    public function __construct(private SafeFiles $files) {}

    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];

        foreach (Brief::query()->where('user_id', $id)->orWhere('agent_id', $id)->get() as $one) {
            $one->paper === null || $this->files->drop([$one->paper]);
            $one->agent_id === $id ? $one->delete() : $one->update(['name' => 'Closed account', 'email' => "closed-{$one->id}", 'phone' => null, 'words' => null, 'paper' => null, 'agreed' => null, 'status' => 'ended']);
            $one->exists && $one->picks()->update(['reply' => null]);
        }
    }
}
