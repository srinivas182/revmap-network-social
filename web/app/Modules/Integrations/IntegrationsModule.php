<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\DataFiles;
use App\Modules\Integrations\Contracts\KeptKeys;
use App\Modules\Integrations\Contracts\KeyAges;
use App\Modules\Integrations\Contracts\MapSource;
use App\Modules\Integrations\Contracts\ServiceNotes;
use App\Platform\Http\MapHost;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;

final class IntegrationsModule extends Module
{
    public function key(): string
    {
        return 'integrations';
    }

    public function name(): string
    {
        return 'Integrations';
    }

    public function description(): string
    {
        return 'Connects outside services, such as payments, email and SMS, without a developer.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function bindings(): array
    {
        return [Credentials::class => Integrations::class, ServiceNotes::class => Integrations::class, KeyAges::class => Integrations::class, KeptKeys::class => Integrations::class, DataFiles::class => Integrations::class, MapSource::class => Maps::class, MapHost::class => Maps::class];
    }

    public function samples(): string
    {
        return MapSamples::class;
    }

    public function overview(): string
    {
        return IntegrationsOverview::class;
    }

    public function menu(): array
    {
        return [new MenuItem('Integrations', '/admin/integrations', 'plug', 20, StaffArea::Integrations)];
    }

    public function launch(): string
    {
        return IntegrationsGates::class;
    }
}
