<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Illuminate\Support\Facades\Cache;

final class LedgerOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        return [];
    }

    public function tasks(): array
    {
        $proof = Cache::get('ledger.proof');

        return is_array($proof) && $proof['problems'] !== [] ? [new Task('The ledger is not right', $proof['problems'][0], 'Look', '/admin/ledger', 'bad', 1)] : [];
    }
}
