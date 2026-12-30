<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;

final readonly class PayoutsWork implements ProvidesWork
{
    public function __construct(private Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('payouts.hours');
        $asked = Withdrawal::query()->toBase()->where('status', 'asked')->where('from_at', '<=', now())->selectRaw('count(*) as total, coalesce(sum(net), 0) as cents, min(greatest(from_at, created_at)) as since')->firstOrFail();

        return [
            ...((int) $asked->total > 0 ? [new WorkItem('payouts.asked', StaffArea::Money, 'Payments', $asked->total.((int) $asked->total === 1 ? ' member waits' : ' members wait').' for their money', Cashier::money((int) $asked->cents).' together', '/admin/payouts', CarbonImmutable::parse($asked->since), $hours)] : []),
            ...array_values(Batch::query()->where(fn ($any) => $any->whereIn('status', ['prepared', 'stuck'])->orWhere(fn ($bank) => $bank->where('way', 'bank')->where('status', 'sent')))->orderBy('id')->get()->map(fn (Batch $one): WorkItem => new WorkItem("payouts.{$one->id}.{$one->status}", StaffArea::Money, $one->status === 'stuck' ? 'Payment stopped' : ($one->isAtDesk() ? 'Pay at the bank' : 'Agree to pay'), "{$one->people} payments, ".Cashier::money($one->cents), $one->problem ?? ($one->isAtDesk() ? 'Pay the file at the bank of SRE, and then press Paid.' : 'A second person must look at it.'), "/admin/payouts/batches/{$one->id}", $one->created_at, $one->status === 'stuck' ? 4 : $hours, $one->status === 'stuck' || $one->isAtDesk() ? null : ($one->agreed_by ?? $one->prepared_by)))->all()),
            ...array_values(Profile::query()->with('user:id,name')->where('status', 'waiting')->orderBy('updated_at')->limit(200)->get()->map(fn (Profile $one): WorkItem => new WorkItem("tax.{$one->id}", StaffArea::Money, 'Tax details', $one->user->name, implode(' ', $one->doubts ?? []), "/admin/payouts/people/{$one->id}", $one->updated_at, $hours, $one->user_id))->all()),
        ];
    }
}
