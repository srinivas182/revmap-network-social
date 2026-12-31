<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\AgencyListings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class AgencyHomes implements AgencyListings
{
    public function active(int $agencyId, ?string $source = null): array
    {
        return $this->fromCrm($agencyId)->when($source !== null, fn (Builder $query) => $query->where('source', $source))->where('status', Status::Active->value)->get()
            ->mapWithKeys(fn (Listing $one): array => [Listings::theirNumber($one) => $one->address()])->all();
    }

    public function standing(int $agencyId, string $source): array
    {
        $found = [];

        foreach ($this->fromCrm($agencyId)->where('source', $source)->with('media')->lazyById(200) as $home) {
            $missing = $home->status === Status::Draft ? $home->missing() : [];
            $found[Listings::theirNumber($home)] = match (true) {
                $home->held_at !== null => ['status' => 'removed', 'reason' => "SRE took it off the site: {$home->held_why}", 'link' => null],
                $home->status->isPublic() => ['status' => 'live', 'reason' => null, 'link' => url("/property/{$home->id}")],
                in_array($home->status, [Status::Draft, Status::EarlyAccess], true) => ['status' => 'draft', 'reason' => $home->status === Status::EarlyAccess ? 'In Early Access.' : ($missing === [] ? 'Choose a package on Social Real Estate to publish it.' : 'Still needed: '.implode('; ', $missing).'.'), 'link' => null],
                default => ['status' => 'removed', 'reason' => null, 'link' => null],
            };
        }

        return $found;
    }

    public function origin(int $listingId): ?array
    {
        $home = Listing::query()->whereNotNull('source')->whereNotNull('external_id')->whereKey($listingId)->first();

        return $home === null ? null : ['source' => (string) $home->source, 'externalId' => Listings::theirNumber($home)];
    }

    public function bySource(int $agencyId): array
    {
        return $this->fromCrm($agencyId)->toBase()->whereNotNull('source')->where('status', Status::Active->value)->selectRaw('source, count(*) as total')->groupBy('source')->pluck('total', 'source')->map(fn (mixed $total): int => (int) $total)->all();
    }

    public function held(int $agencyId): array
    {
        return Listing::query()->toBase()->where('agency_id', $agencyId)->whereNotNull('agent_id')->where('status', '<>', Status::Sold->value)->selectRaw('agent_id, count(*) as total')->groupBy('agent_id')->pluck('total', 'agent_id')->map(fn (mixed $total): int => (int) $total)->all();
    }

    public function tally(int $agencyId, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array
    {
        $found = [];

        foreach (['market', 'added', 'sold', 'opens'] as $what) {
            $rows = $this->behind($agencyId, $what, $from, $to, $agents)->toBase()->selectRaw('coalesce(agent_id, 0) as agent, count(*) as total, coalesce(sum(sold_price), 0) as value')->groupBy('agent')->get();

            foreach ($rows as $row) {
                $found[(int) $row->agent] ??= ['market' => 0, 'added' => 0, 'sold' => 0, 'value' => 0, 'opens' => 0];
                $found[(int) $row->agent][$what] = (int) $row->total;
                $what === 'sold' && $found[(int) $row->agent]['value'] = (int) $row->value;
            }
        }

        return $found;
    }

    public function byStatus(int $agencyId, ?array $agents = null): array
    {
        // The same homes as on the page My listings: where they are the first agent, and where they are another one.
        $found = Listing::query()->where('agency_id', $agencyId)->when($agents !== null, fn (Builder $query) => $query->where(function (Builder $any) use ($agents): void {
            $any->whereIn('agent_id', $agents ?? []);
            collect($agents)->each(fn (int $one) => $any->orWhereJsonContains('with_agents', $one));
        }))->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return array_map(fn (Status $one): array => ['key' => $one->value, 'label' => $one->label(), 'value' => (int) ($found[$one->value] ?? 0)], Status::cases());
    }

    public function records(int $agencyId, string $what, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array
    {
        $when = ['sold' => 'sold_on', 'opens' => 'listing_visits.starts_at'][$what] ?? 'published_at';

        return array_values($this->behind($agencyId, $what, $from, $to, $agents)->select('listings.*')->when($what === 'opens', fn (Builder $query) => $query->addSelect('listing_visits.starts_at as seen_at'))->orderByRaw("{$when} desc nulls last")->orderByDesc('listings.id')->limit(500)->get()->map(fn (Listing $one): array => [
            'id' => $one->id, 'title' => $one->address() ?: 'No address yet', 'agent' => $one->agent_id,
            'note' => $what === 'sold' ? ($one->sold_price ? '$'.number_format($one->sold_price) : 'No price given') : $one->status->label().($what === 'opens' ? '' : ", {$one->priceLabel()}"),
            'at' => match ($what) {
                'sold' => $one->sold_on?->toDateString(), 'opens' => CarbonImmutable::parse((string) $one->getAttribute('seen_at'))->toIso8601String(), default => $one->published_at?->toIso8601String(),
            },
        ])->all());
    }

    public function soldByMonth(int $agencyId, CarbonImmutable $from, ?array $agents = null): array
    {
        return $this->behind($agencyId, 'sold', $from, CarbonImmutable::now(), $agents)->toBase()->selectRaw("to_char(sold_on, 'YYYY-MM') as month, count(*) as total")->groupBy('month')->pluck('total', 'month')->map(fn (mixed $total): int => (int) $total)->all();
    }

    /**
     * One question for a number and for its list, so they can never differ.
     *
     * @param  list<int>|null  $agents
     * @return Builder<Listing>
     */
    private function behind(int $agencyId, string $what, CarbonImmutable $from, CarbonImmutable $to, ?array $agents): Builder
    {
        $query = Listing::query()->where('agency_id', $agencyId)->when($agents !== null, fn (Builder $some) => $some->whereIn('agent_id', $agents));

        return match ($what) {
            'sold' => $query->where('status', Status::Sold->value)->whereBetween('sold_on', [$from->setTimezone('Australia/Melbourne')->toDateString(), $to->setTimezone('Australia/Melbourne')->toDateString()]),
            'added' => $query->whereBetween('published_at', [$from, $to]),
            'opens' => $query->join('listing_visits', 'listing_visits.listing_id', '=', 'listings.id')->whereBetween('listing_visits.ends_at', [$from, $to->min(CarbonImmutable::now())]),
            default => $query->whereIn('status', Status::live()),
        };
    }

    public function needing(int $agencyId, int $most = 50): array
    {
        $found = [];

        foreach ($this->fromCrm($agencyId)->whereIn('status', [...Status::live(), Status::Draft])->with('media')->lazyById(200) as $home) {
            if (($missing = $home->missing()) !== []) {
                $found[] = ['id' => $home->id, 'address' => $home->address() ?: 'No address yet', 'missing' => $missing];
            }

            if (count($found) === $most) {
                break;
            }
        }

        return $found;
    }

    public function besides(int $agentId): array
    {
        return array_values(array_map(intval(...), Listing::query()->whereJsonContains('with_agents', $agentId)->pluck('id')->all()));
    }

    /** @return Builder<Listing> */
    private function fromCrm(int $agencyId): Builder
    {
        return Listing::query()->where('agency_id', $agencyId)->whereNotNull('external_id');
    }
}
