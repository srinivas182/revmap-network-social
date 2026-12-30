<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Modules\Integrations\Contracts\Credentials;

/** SRE pays from its own bank, with one file for all payments. A person says when it is done. */
final readonly class BankWay implements Way
{
    public function __construct(private Credentials $credentials) {}

    public function key(): string
    {
        return 'bank';
    }

    public function label(): string
    {
        return 'Bank transfer';
    }

    public function missing(): ?string
    {
        return $this->credentials->for('bank-file') === null ? 'The bank account of SRE, in Integrations.' : null;
    }

    /** Nothing leaves by itself. The batch waits until someone at SRE paid it at the bank. */
    public function send(Batch $batch): void
    {
        $batch->withdrawals()->where('status', 'sending')->update(['status' => 'sent', 'sent_at' => now()]);
        $batch->update(['status' => 'sent', 'sent_at' => now(), 'problem' => null]);
    }

    public function follow(Batch $batch): void {}

    public function late(Withdrawal $one): void {}

    public function stop(Batch $batch): void {}
}
