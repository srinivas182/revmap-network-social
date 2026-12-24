<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\AgencyListings;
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

    public function needing(int $agencyId, int $most = 50): array
    {
        $found = [];

        foreach ($this->fromCrm($agencyId)->whereIn('status', Status::live())->with('media')->lazyById(200) as $home) {
            if (($missing = $home->missing()) !== []) {
                $found[] = ['id' => $home->id, 'address' => $home->address() ?: 'No address yet', 'missing' => $missing];
            }

            if (count($found) === $most) {
                break;
            }
        }

        return $found;
    }

    /** @return Builder<Listing> */
    private function fromCrm(int $agencyId): Builder
    {
        return Listing::query()->where('agency_id', $agencyId)->whereNotNull('external_id');
    }
}
