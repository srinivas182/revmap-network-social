<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Leads\Contracts\LeadFacts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class LeadToSoldly implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600, 14400];

    public function __construct(public readonly int $connectionId, public readonly int $leadId, public readonly string $home)
    {
        $this->onQueue('feeds');
    }

    public function handle(Soldly $soldly, LeadFacts $leads): void
    {
        $account = SoldlyAccount::query()->where('state', '!=', 'ended')->whereKey($this->connectionId)->first();
        $lead = $leads->forCrm($this->leadId);

        // Soldly needs an email. A lead with only a phone number stays here.
        if ($account === null || $lead === null || $lead['email'] === null) {
            return;
        }

        try {
            $soldly->post($account, 'enquiries', array_filter(['listing_id' => $this->home, 'source' => 'socialrealestate.ai', 'name' => $lead['name'], 'email' => $lead['email'], 'phone' => $lead['phone'], 'message' => $lead['message']], fn (?string $one): bool => $one !== null), "sre-lead-{$this->leadId}");
        } catch (SoldlyProblem $problem) {
            $problem->kind === SoldlyProblem::ENDED || throw $problem;
        }
    }
}
