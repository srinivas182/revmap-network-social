<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

/** One way in which money goes from SRE to a member. To add another, add a class and put it in Ways. */
interface Way
{
    public function key(): string;

    /** The words that HQ and members read. */
    public function label(): string;

    /** What is still needed before this way can be used, or null. */
    public function missing(): ?string;

    /** Starts an agreed batch. It may stop anywhere and start again, and never pays twice. */
    public function send(Batch $batch): void;

    /** Looks how far a batch is. */
    public function follow(Batch $batch): void;

    /** Looks again at a payment that arrived, because a bank can send money back days later. */
    public function late(Withdrawal $one): void;

    /** Makes sure that nothing of a batch is on its way any more, or throws Refused. */
    public function stop(Batch $batch): void;
}
