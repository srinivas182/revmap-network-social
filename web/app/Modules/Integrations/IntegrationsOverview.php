<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;

final class IntegrationsOverview implements ProvidesOverview
{
    public function __construct(private readonly Catalogue $catalogue) {}

    public function kpis(): array
    {
        $ready = count(array_filter($this->catalogue->all(), fn (Service $service): bool => $service->planned === null));
        $on = Integration::query()->where('is_on', true)->count();

        return [new Kpi(
            'Services connected', "{$on} of {$ready}", $on === $ready ? 'All ready' : ($ready - $on).' to set up',
            $on === $ready ? 'good' : 'plain', '/admin/integrations', order: 40,
        )];
    }

    public function tasks(): array
    {
        $saved = Integration::query()->get()->keyBy('service');
        $tasks = [];

        foreach ($this->catalogue->all() as $service) {
            if ($service->planned !== null) {
                continue;
            }

            $integration = $saved->get($service->key);

            if ($integration?->test_ok === false) {
                $tasks[] = new Task("Fix {$service->name}", (string) $integration->test_message, 'Open', "/admin/integrations/{$service->key}", 'bad', 2);
            } elseif ($integration === null && in_array($service->key, ['brevo', 'stripe', 'cloudflare-r2'], true)) {
                $tasks[] = new Task("Set up {$service->name}", $service->purpose, 'Set up', "/admin/integrations/{$service->key}", priority: 6);
            }
        }

        return $tasks;
    }
}
