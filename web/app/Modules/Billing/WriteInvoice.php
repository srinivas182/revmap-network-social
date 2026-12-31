<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The invoice comes at once when a home is sold, let or taken off, or its price goes up. The clock is only the second chance. */
final class WriteInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $payerId) {}

    public function handle(Invoices $invoices): void
    {
        $invoices->write($this->payerId);
    }
}
