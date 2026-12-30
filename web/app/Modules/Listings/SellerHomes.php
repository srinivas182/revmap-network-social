<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\SoldHome;
use App\Platform\Support\HomeTime;
use Illuminate\Support\Str;

final readonly class SellerHomes implements OwnerHomes
{
    public function __construct(private Listings $listings, private FileStore $files, private PublicHomes $homes) {}

    public function of(array $ids): array
    {
        return Listing::query()->whereKey($ids)->with('media')->get()->mapWithKeys(function (Listing $one): array {
            $photos = $one->media->filter(fn (Media $media): bool => $media->kind === 'photo' && $media->status === 'ready');
            $isLive = in_array($one->status->value, Status::live(), true);
            $page = $one->isShown() ? $this->homes->page($one->id) : null;

            return [$one->id => new SoldHome(
                $one->id, $one->address() ?: 'No address yet', $one->state, HomeTime::zone($one->state), $one->status->value, $one->status->label(), $one->status === Status::Draft, $isLive && $one->held_at === null, $one->status === Status::Sold, $one->status === Status::Sold && $one->sold_price !== null ? '$'.number_format($one->sold_price) : $one->priceLabel(),
                $photos->first()?->toView($this->files)['urls']['m'] ?? null, $photos->count(), $page === null ? null : "/property/{$page['slug']}", $one->agent_id, $one->agency_id, $one->by_owner, $one->fromCrm(), $isLive ? [] : $one->missing(), $this->listings->needsPackage($one), $one->pay_by,
                $isLive && $one->published_at !== null ? (int) $one->published_at->diffInDays(now()) : null,
            )];
        })->all();
    }

    public function start(User $owner, array $fields): int
    {
        return $this->listings->save(new Listing(['agent_id' => $owner->id, 'created_by' => $owner->id, 'by_owner' => true, 'is_rental' => false]), $fields, $owner)->id;
    }

    public function forAgent(int $agentId, ?int $agencyId, array $fields, User $by, bool $isRental = false): int
    {
        return $this->listings->save(new Listing(['agent_id' => $agentId, 'agency_id' => $agencyId, 'created_by' => $by->id, 'is_rental' => $isRental]), $fields, $by)->id;
    }

    public function hand(int $id, int $agentId, ?int $agencyId, User $by): void
    {
        $this->listings->save(Listing::query()->lockForUpdate()->findOrFail($id), ['agent_id' => $agentId, 'agency_id' => $agencyId, 'by_owner' => false], $by);
    }

    public function askToPay(int $id, ?int $sellerId): void
    {
        Listing::query()->whereKey($id)->update(['pay_by' => $sellerId]);
    }

    public function takeOff(int $id, User $by): bool
    {
        $home = Listing::query()->lockForUpdate()->find($id);

        if ($home === null || $home->status === Status::Sold) {
            return true;
        }

        if ($home->fromCrm()) {
            return ! in_array($home->status->value, Status::live(), true);
        }

        in_array($home->status, [Status::Withdrawn, Status::OffMarket], true) || $this->listings->save($home, ['status' => Status::Withdrawn, 'pay_by' => null], $by);

        return true;
    }

    public function package(int $id): ?string
    {
        return Listing::query()->whereKey($id)->value('package');
    }

    public function place(array $address): string
    {
        return Waiting::placeOf($address, false);
    }

    public function twin(array $address, ?int $except): bool
    {
        return Listing::query()->where(['state' => $address['state'], 'postcode' => $address['postcode'], 'is_rental' => false])->whereRaw('lower(suburb) = ?', [Str::lower((string) $address['suburb'])])->whereIn('status', Status::live())
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))->get()->contains(fn (Listing $one): bool => Listings::place($one->only(['unit', 'street_number', 'street'])) === Listings::place($address));
    }
}
