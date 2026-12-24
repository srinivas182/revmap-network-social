<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

final class BillingWork implements ProvidesWork
{
    public function __construct(private readonly Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('billing.refund-hours');
        $asks = RefundAsk::query()->with('bill.payer')->where('status', 'waiting')->orderBy('id')->limit(200)->get()->map(fn (RefundAsk $one): WorkItem => new WorkItem("refund.{$one->id}", StaffArea::Money, 'Refund asked', "{$one->bill->payer->name}, ".Bill::money($one->bill->total - $one->bill->refunded), $one->words, "/admin/money?search={$one->bill->number}", $one->created_at, $hours, $one->user_id));
        $failed = Refund::query()->with('bill.payer')->where('status', 'failed')->where('updated_at', '>', now()->subDays(60))->whereHas('bill', fn ($bill) => $bill->where('status', 'paid')->whereColumn('refunded', '<', 'total'))
            // Given again since then, so it is solved.
            ->whereNotExists(fn ($later) => $later->from('refunds as later')->whereColumn('later.bill_id', 'refunds.bill_id')->whereColumn('later.id', '>', 'refunds.id'))->orderBy('id')->limit(100)->get()->map(fn (Refund $one): WorkItem => new WorkItem("refund-failed.{$one->id}", StaffArea::Money, 'Refund failed', "{$one->bill->payer->name}, ".Bill::money($one->amount), $one->problem ?? 'The bank did not take it.', "/admin/money?search={$one->bill->number}", $one->created_at, $hours));

        return [...array_values($asks->all()), ...array_values($failed->all())];
    }
}
