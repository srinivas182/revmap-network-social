<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Leads\Contracts\ReferredLeads;
use App\Platform\Events\EventRecorder;
use Illuminate\Support\Facades\DB;

/** They did not write themselves, so no conversation starts in their name. The agent calls or writes first. */
final readonly class Referred implements ReferredLeads
{
    public function __construct(private EventRecorder $events, private Alerts $alerts) {}

    public function take(int $referralId, int $agentId, ?int $agencyId, string $about, string $name, ?string $email, ?string $phone, ?string $words, string $agreed): int
    {
        $target = new Target('referral', $referralId, mb_substr($about, 0, 200), '', $agencyId === null ? Board::ofPerson($agentId, 'home') : Board::ofAgency($agencyId), $agentId, $agentId, true);
        $lead = DB::transaction(function () use ($target, $referralId, $agentId, $name, $email, $phone, $words, $agreed): Lead {
            $lead = Lead::query()->create(['board' => $target->board, 'list' => 'own', 'type' => preg_match('/^Referred (buyer|seller|tenant|investor)\b/i', $target->about, $said) === 1 ? strtolower($said[1]) : null, 'stage_id' => Board::stages($target->board, 'own')->firstOrFail()->id, 'kind' => 'referral', 'subject_id' => $referralId, 'about' => $target->about, 'agent_id' => $agentId, 'name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $words, 'agreed' => $agreed, 'score' => 40, 'reasons' => ['Somebody they know sent them'], 'moved_at' => now()]);
            $lead->note('came', $words, null);
            $this->events->record(new LeadCame($lead->id, $lead->kind, $lead->subject_id));

            return $lead;
        });
        $this->alerts->came($lead, $target, true);

        return $lead->id;
    }
}
