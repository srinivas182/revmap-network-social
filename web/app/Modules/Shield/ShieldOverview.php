<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Illuminate\Support\Facades\DB;

final class ShieldOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        $open = Alarm::query()->where('state', '!=', 'closed')->where('is_drill', false)->count();
        $stopped = (int) DB::table('security_signs')->where('what', 'blocked')->where('is_drill', false)->where('minute', '>=', now()->subDay())->sum('times');

        return [new Kpi('Security', $open === 0 ? 'Quiet' : "{$open} open", number_format($stopped).' tries stopped today', $open === 0 ? 'good' : 'bad', '/admin/security', order: 48)];
    }

    public function tasks(): array
    {
        return array_values(Alarm::query()->where(['state' => 'new', 'level' => 'high', 'is_drill' => false])->latest('id')->limit(2)->get()->map(fn (Alarm $one): Task => new Task($one->title, $one->words, 'Open', '/admin/security', 'bad', 1))->all());
    }
}
