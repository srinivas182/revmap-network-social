<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\Till;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Illuminate\Support\Str;

final class BillingOverview implements ProvidesOverview
{
    public function __construct(private readonly Features $features, private readonly Till $till) {}

    public function kpis(): array
    {
        $months = Money::months(6);

        return $this->features->audience('billing.on') === Audience::Off ? [] : [new Kpi('Taken this month', Bill::money($months[count($months) - 1]['total']), 'After refunds', 'good', '/admin/money', array_column($months, 'total'), 12)];
    }

    public function tasks(): array
    {
        $count = Bill::query()->toBase()->selectRaw("count(*) filter (where status = 'late') as late, count(*) filter (where problem = 'disputed') as disputed")->first();
        [$late, $disputed] = [(int) ($count->late ?? 0), (int) ($count->disputed ?? 0)];
        $failed = Refund::query()->where('status', 'failed')->where('created_at', '>', now()->subDays(30))->count();
        $isShut = $this->features->audience('billing.on') !== Audience::Off && ! $this->till->isOpen();

        return array_values(array_filter([
            $isShut ? new Task('Buying is switched on but closed', 'Add Stripe in Integrations, and your business name and ABN in the settings.', 'Open settings', '/admin/modules', 'warn', 2) : null,
            $disputed > 0 ? new Task("{$disputed} ".Str::plural('payment', $disputed).' disputed by a bank', 'Look at it in Stripe. There is a last day to answer.', 'Open', '/admin/money?show=disputed', 'bad', 1) : null,
            $late > 0 ? new Task("{$late} ".Str::plural('invoice', $late).' overdue', 'Call them, or wait. They cannot publish new homes until it is paid.', 'Open', '/admin/money?show=late', 'warn', 3) : null,
            $failed > 0 ? new Task("{$failed} ".Str::plural('refund', $failed).' did not go through', 'Try again, or send the money another way.', 'Open', '/admin/money?show=refund-failed', 'bad', 2) : null,
        ]));
    }
}
