<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Launch\Gate;
use App\Platform\Launch\ProvidesGates;

final readonly class FeedsGates implements ProvidesGates
{
    public function __construct(private Features $features) {}

    public function gates(): array
    {
        $eagle = $this->features->audience('feeds.eagle') !== Audience::Off;
        $sent = Connection::query()->where('is_on', true)->whereNotNull('last_applied_at')->count();

        return [
            new Gate('eagle', 'Eagle is accepted', $eagle, 'MRI adds Social Real Estate, and 20 to 30 real files pass. Then switch on "Eagle (MRI) is open".', 'Wes', '/admin/feeds', order: 20),
            new Gate('crm', 'A real CRM sends homes', $sent > 0, $sent === 0 ? 'No agency sends homes yet.' : "{$sent} CRM links sent something.", 'MCS', '/admin/feeds', order: 21),
        ];
    }
}
