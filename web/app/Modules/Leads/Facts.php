<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Leads\Contracts\LeadFacts;
use stdClass;

final class Facts implements LeadFacts
{
    public function ofAdverts(array $adverts): array
    {
        return Lead::query()->toBase()->join('lead_stages', 'lead_stages.id', '=', 'stage_id')->where('leads.kind', 'advert')->whereIn('subject_id', $adverts)
            ->selectRaw("subject_id, count(*) as leads, count(answered_at) as answered, count(*) filter (where lead_stages.kind = 'won') as won, coalesce(sum(value) filter (where lead_stages.kind = 'won'), 0) as value")->groupBy('subject_id')->get()
            ->mapWithKeys(fn (stdClass $one): array => [(int) $one->subject_id => ['leads' => (int) $one->leads, 'answered' => (int) $one->answered, 'won' => (int) $one->won, 'value' => (int) $one->value]])->all();
    }

    public function weeks(array $adverts, int $weeks): array
    {
        return Lead::query()->toBase()->where('kind', 'advert')->whereIn('subject_id', $adverts)->where('created_at', '>=', now()->subWeeks($weeks - 1)->startOfWeek())
            ->selectRaw("date_trunc('week', created_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week')->map(fn (mixed $total): int => (int) $total)->all();
    }

    public function forCrm(int $leadId): ?array
    {
        $lead = Lead::query()->whereNull('cleared_at')->whereKey($leadId)->first();

        return $lead === null ? null : ['name' => $lead->name, 'email' => $lead->email, 'phone' => $lead->phone, 'message' => $lead->message];
    }
}
