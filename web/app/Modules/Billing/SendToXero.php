<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Integrations\Contracts\ServiceNotes;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

final class SendToXero extends Command
{
    protected $signature = 'billing:xero';

    protected $description = 'Send new invoices, payments and refunds to Xero';

    public function handle(Xero $xero, ServiceNotes $notes): int
    {
        if (! $xero->isReady()) {
            return self::SUCCESS;
        }

        $failed = 0;
        $bills = Bill::query()->with(['payer', 'lines'])->whereNotNull('number')->where('total', '>', 0)->where('status', '<>', 'cancelled')->where(fn ($any) => $any->whereNull('xero_id')->orWhere(fn ($paid) => $paid->where('status', 'paid')->whereNull('xero_paid_at')))->orderByRaw('xero_problem is not null')->orderBy('id')->limit(50)->get();

        foreach ($bills as $bill) {
            $failed += $this->try($bill, fn () => $xero->bill($bill));
        }

        foreach (Refund::query()->with('bill.payer')->where('status', 'done')->whereNull('xero_id')->whereHas('bill', fn ($bill) => $bill->whereNotNull('xero_paid_at'))->orderByRaw('xero_problem is not null')->orderBy('id')->limit(50)->get() as $refund) {
            $failed += $this->try($refund, fn () => $xero->refund($refund));
        }

        $notes->write('xero', $failed === 0 ? 'Everything is in Xero.' : "{$failed} did not go in. See Money for the reason. We try again by ourselves.");

        return self::SUCCESS;
    }

    private function try(Bill|Refund $one, Closure $send): int
    {
        try {
            $send();

            return 0;
        } catch (Throwable $problem) {
            $one->update(['xero_problem' => mb_substr($problem instanceof RequestException || $problem instanceof ConnectionException ? 'Xero did not answer.' : $problem->getMessage(), 0, 190)]);

            return 1;
        }
    }
}
