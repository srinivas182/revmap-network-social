<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Modules\Integrations\Contracts\DataFiles;
use App\Modules\Integrations\Contracts\ServiceNotes;
use App\Platform\Events\RecordedEvent;

/** Admin switched a data file on in Integrations, so we fetch it. */
final class OnDataSwitched
{
    public function __construct(private readonly ServiceNotes $notes, private readonly DataFiles $files) {}

    public function handle(RecordedEvent $event): void
    {
        $service = (string) $event->payload['service'];

        if ($event->payload['on'] && in_array($service, ['gnaf', 'school-zones'], true) && $this->files->state($service)['values']['address'] !== '') {
            $this->notes->write($service, 'Loading. This can take some minutes, or an hour for a whole country.');
            LoadData::dispatch($service)->afterCommit();
        }
    }
}
