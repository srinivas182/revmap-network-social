<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Leads\Contracts\LeadFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

final class Facts implements LeadFacts
{
    public function ofAdverts(array $adverts): array
    {
        return Lead::query()->toBase()->join('lead_stages', 'lead_stages.id', '=', 'stage_id')->where('leads.kind', 'advert')->whereIn('subject_id', $adverts)
            ->selectRaw("subject_id, count(*) as leads, count(answered_at) as answered, count(*) filter (where lead_stages.kind = 'won') as won, coalesce(sum(value) filter (where lead_stages.kind = 'won'), 0) as value")->groupBy('subject_id')->get()
            ->mapWithKeys(fn (stdClass $one): array => [(int) $one->subject_id => ['leads' => (int) $one->leads, 'answered' => (int) $one->answered, 'won' => (int) $one->won, 'value' => (int) $one->value]])->all();
    }

    public function people(int $listingId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Lead::query()->where(['kind' => 'home', 'subject_id' => $listingId])->whereBetween('created_at', [$from, $to])->orderBy('id')->limit(2000)->select(['id', 'person_id', 'wants', 'created_at'])->selectRaw("exists (select 1 from lead_events e where e.lead_id = leads.id and e.kind = 'offer') as offered")->get()
            ->map(fn (Lead $one): array => ['user' => $one->person_id, 'day' => $one->created_at->toDateString(), 'did' => array_values(array_filter([array_intersect($one->wants, ['visit', 'offer']) === [] || count($one->wants) > 1 ? 'asked' : null, in_array('visit', $one->wants, true) ? 'visit' : null, in_array('offer', $one->wants, true) || (bool) $one->getAttribute('offered') ? 'offer' : null]))])->all());
    }

    public function clients(int $agentId): array
    {
        return Lead::query()->where('agent_id', $agentId)->whereNotNull('person_id')->whereNull('ended_at')->whereNull('cleared_at')->orderBy('id')->limit(500)->get(['id', 'person_id', 'name', 'about'])->mapWithKeys(fn (Lead $one): array => [(int) $one->person_id => ['name' => $one->name, 'about' => $one->about]])->all();
    }

    public function won(int $listingId): array
    {
        return array_values(Lead::query()->where(['kind' => 'home', 'subject_id' => $listingId])->whereHas('stage', fn ($one) => $one->where('kind', 'won'))->pluck('id')->map(fn (mixed $id): string => "lead:{$id}")->all());
    }

    public function buyers(int $listingId): array
    {
        return array_values(Lead::query()->where(['kind' => 'home', 'subject_id' => $listingId])->whereNotNull('person_id')->whereHas('stage', fn ($one) => $one->where('kind', 'won'))->pluck('person_id')->unique()->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function weeks(array $adverts, int $weeks): array
    {
        return Lead::query()->toBase()->where('kind', 'advert')->whereIn('subject_id', $adverts)->where('created_at', '>=', now()->subWeeks($weeks - 1)->startOfWeek())
            ->selectRaw("date_trunc('week', created_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week')->map(fn (mixed $total): int => (int) $total)->all();
    }

    public function held(int $agencyId): array
    {
        return Lead::query()->toBase()->where('board', Board::ofAgency($agencyId))->whereNotNull('agent_id')->whereNull('ended_at')->selectRaw('agent_id, count(*) as total')->groupBy('agent_id')->pluck('total', 'agent_id')->map(fn (mixed $total): int => (int) $total)->all();
    }

    public function tally(int $agencyId, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array
    {
        $middle = 'percentile_cont(0.5) within group (order by extract(epoch from answered_at - leads.created_at)) as wait';
        $found = [];

        foreach (['leads', 'waiting', 'won'] as $what) {
            foreach ($this->behind($agencyId, $what, $from, $to, $agents)->toBase()->selectRaw('coalesce(agent_id, 0) as agent, count(*) as total, '.$middle)->groupBy('agent')->get() as $row) {
                $found[(int) $row->agent] ??= ['leads' => 0, 'waiting' => 0, 'wait' => null, 'won' => 0];
                $found[(int) $row->agent][$what] = (int) $row->total;
                $what === 'leads' && $row->wait !== null && $found[(int) $row->agent]['wait'] = (int) round((float) $row->wait / 60);
            }
        }

        $wait = $this->behind($agencyId, 'leads', $from, $to, $agents)->toBase()->selectRaw($middle)->value('wait');

        return ['wait' => $wait === null ? null : (int) round((float) $wait / 60), 'agents' => $found];
    }

    public function records(int $agencyId, string $what, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array
    {
        return array_values($this->behind($agencyId, $what, $from, $to, $agents)->with('stage')->latest('id')->limit(500)->get()->map(fn (Lead $one): array => ['id' => $one->id, 'title' => $one->name, 'note' => "{$one->about}. {$one->stage->name}", 'at' => $one->created_at->toIso8601String(), 'agent' => $one->agent_id])->all());
    }

    public function byMonth(int $agencyId, CarbonImmutable $from, ?array $agents = null): array
    {
        return $this->behind($agencyId, 'leads', $from, CarbonImmutable::now(), $agents)->toBase()->selectRaw("to_char(leads.created_at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, count(*) as total")->groupBy('month')->pluck('total', 'month')->map(fn (mixed $total): int => (int) $total)->all();
    }

    public function byType(int $agencyId, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array
    {
        return $this->behind($agencyId, 'leads', $from, $to, $agents)->toBase()->selectRaw("coalesce(leads.type, 'other') as what, count(*) as total")->groupBy('what')->orderByDesc('total')->orderBy('what')->pluck('total', 'what')->map(fn (mixed $one): int => (int) $one)->all();
    }

    public function asked(array $homes, CarbonImmutable $since): array
    {
        return array_values(Lead::query()->toBase()->where('kind', 'home')->whereIn('subject_id', $homes)->where('created_at', '>=', $since)->distinct()->pluck('subject_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * One question for a number and for its list, so they can never differ.
     *
     * @param  list<int>|null  $agents
     * @return Builder<Lead>
     */
    private function behind(int $agencyId, string $what, CarbonImmutable $from, CarbonImmutable $to, ?array $agents): Builder
    {
        $query = Lead::query()->where('board', Board::ofAgency($agencyId))->when($agents !== null, fn (Builder $some) => $some->whereIn('agent_id', $agents));

        return match ($what) {
            'waiting' => $query->whereNull('answered_at')->whereNull('ended_at'),
            'won' => $query->whereBetween('ended_at', [$from, $to])->whereHas('stage', fn (Builder $stage) => $stage->where('kind', 'won')),
            default => $query->whereBetween('leads.created_at', [$from, $to]),
        };
    }

    public function days(int $listingId, int $days): array
    {
        $found = Lead::query()->toBase()->where(['kind' => 'home', 'subject_id' => $listingId])->where('created_at', '>=', today()->subDays($days - 1))->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');

        return collect(range($days - 1, 0))->mapWithKeys(fn (int $ago): array => [$day = today()->subDays($ago)->toDateString() => (int) ($found[$day] ?? 0)])->all();
    }

    public function ofHome(int $listingId): array
    {
        $leads = fn () => Lead::query()->toBase()->where(['leads.kind' => 'home', 'subject_id' => $listingId]);
        $sum = $leads()->selectRaw('count(*) as total, count(*) filter (where created_at >= ?) as week, count(*) filter (where answered_at is null and ended_at is null) as waiting', [now()->subWeek()])->first();
        $did = $leads()->join('lead_events', 'lead_events.lead_id', '=', 'leads.id')->selectRaw("count(distinct leads.id) filter (where lead_events.kind = 'booked') as booked, count(distinct leads.id) filter (where lead_events.kind = 'visited') as came, count(distinct leads.id) filter (where lead_events.kind = 'feedback' and lead_events.words like 'Likes it%') as liked")->first();
        $weeks = $leads()->where('created_at', '>=', now()->subWeeks(7)->startOfWeek())->selectRaw("date_trunc('week', created_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week')->map(fn (mixed $total): int => (int) $total)->all();

        return ['all' => (int) ($sum->total ?? 0), 'week' => (int) ($sum->week ?? 0), 'waiting' => (int) ($sum->waiting ?? 0), 'booked' => (int) ($did->booked ?? 0), 'came' => (int) ($did->came ?? 0), 'liked' => (int) ($did->liked ?? 0), 'weeks' => $weeks];
    }

    public function forCrm(int $leadId): ?array
    {
        $lead = Lead::query()->whereNull('cleared_at')->whereKey($leadId)->first();

        return $lead === null ? null : ['name' => $lead->name, 'email' => $lead->email, 'phone' => $lead->phone, 'message' => $lead->message];
    }

    public function answers(int $agentId): ?int
    {
        // A question without an answer counts as long as it waits, so silence never looks fast.
        $found = Lead::query()->toBase()->where('agent_id', $agentId)->whereIn('kind', ['home', 'agent'])->whereBetween('created_at', [now()->subDays(90), now()->subHours(2)])->selectRaw('count(*) as total, percentile_cont(0.5) within group (order by extract(epoch from coalesce(answered_at, now()) - created_at) / 60) as middle')->first();

        return $found === null || (int) $found->total < 5 ? null : (int) round((float) $found->middle);
    }

    public function knewBefore(int $leadId, CarbonImmutable $at): bool
    {
        $lead = Lead::query()->find($leadId);

        return $lead !== null && ($lead->email !== null || $lead->phone !== null || $lead->person_id !== null) && Lead::query()->where('board', $lead->board)->where('created_at', '<', $at)
            ->where(fn ($any) => $any->when($lead->email !== null, fn ($one) => $one->orWhere('email', $lead->email))->when($lead->phone !== null, fn ($one) => $one->orWhere('phone', $lead->phone))->when($lead->person_id !== null, fn ($one) => $one->orWhere('person_id', $lead->person_id)))->exists();
    }
}
