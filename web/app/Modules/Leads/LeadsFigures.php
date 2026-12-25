<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Reports\Figure;
use App\Platform\Reports\Months;
use App\Platform\Reports\ProvidesFigures;
use Illuminate\Support\Facades\DB;

final class LeadsFigures implements ProvidesFigures
{
    public function figures(array $months): array
    {
        return [new Figure('Growth', 'Leads', Months::of(DB::table('leads'), 'created_at', $months), 'Questions to agents and advertisers')];
    }

    public function checks(): array
    {
        return [];
    }
}
