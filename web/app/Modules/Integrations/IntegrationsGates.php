<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\MapSource;
use App\Platform\Launch\Gate;
use App\Platform\Launch\ProvidesGates;

final readonly class IntegrationsGates implements ProvidesGates
{
    public function __construct(private Credentials $credentials, private MapSource $maps) {}

    public function gates(): array
    {
        $on = fn (string $service): bool => $this->credentials->for($service) !== null;
        $page = '/admin/integrations';
        $keys = $this->credentials->for('stripe');
        $isReal = $keys !== null && ! str_contains((string) ($keys['secret_key'] ?? ''), '_test_');

        return [
            new Gate('brevo', 'Email is on (Brevo)', $on('brevo'), 'Without it nobody can join, because the code comes by email.', 'MCS', $page, order: 10),
            new Gate('stripe', 'Card payments are on (Stripe)', $on('stripe') && ($isReal || ! app()->isProduction()), $on('stripe') && ! $isReal ? 'It has test keys. The live site needs live keys.' : 'Packages and adverts are paid with it.', 'Wes', $page, order: 11),
            new Gate('map', 'A map is on', $this->maps->current() !== null, 'OpenStreetMap is free and needs no key.', 'MCS', $page, order: 12),
            new Gate('abn', 'ABN Lookup is on', $on('abn-lookup'), 'It checks every business that joins.', 'MCS', $page, order: 13),
            new Gate('photos', 'Photos are kept apart (Cloudflare R2)', $on('cloudflare-r2'), 'So pages stay fast, and photos survive when a server is lost.', 'MCS', $page, order: 14),
            new Gate('ai', 'Ask SRE has its key (Anthropic)', $on('anthropic'), 'Without it Ask SRE answers from our own pages only.', 'MCS', $page, false, 15),
            new Gate('sms', 'Texts are on (Twilio)', $on('twilio'), 'For codes by text and reminders. Email works without it.', 'MCS', $page, false, 16),
        ];
    }
}
