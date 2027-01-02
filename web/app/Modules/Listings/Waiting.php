<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Modules\Listings\Contracts\Kind;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class Waiting implements HomesToPublish
{
    public function __construct(private readonly FileStore $files, private readonly Listings $listings) {}

    public function waiting(User $user, ?RoleContext $role, ?array $ids = null): array
    {
        return array_values(Listing::query()->where(fn (Builder $any) => $any->where(fn (Builder $own) => $own->ownedBy($user, $role))->when($role?->role === Role::Seller, fn (Builder $asked) => $asked->orWhere('pay_by', $user->id)))->whereNull('package')
            // A home that was taken off and lost its package shows when somebody asks for it.
            ->whereIn('status', $ids === null ? [Status::Draft->value] : [Status::Draft->value, Status::OffMarket->value, Status::Withdrawn->value])->when($ids !== null, fn ($query) => $query->whereKey($ids))
            ->with(['media' => fn ($media) => $media->where('kind', 'photo')->where('status', '<>', 'failed')])->latest('id')->limit(200)->get()->map(function (Listing $one): array {
                $value = $one->is_rental ? $one->rent_week : $one->price;

                return [
                    'id' => $one->id, 'address' => $one->address() ?: 'No address yet', 'rental' => $one->is_rental, 'kind' => $one->kind->value, 'kindLabel' => $one->category ?? $one->kind->label(), 'value' => $value === 0 ? null : $value, 'price' => $one->priceLabel(),
                    'photo' => $one->media->first(fn (Media $photo): bool => $photo->status === 'ready')?->toView($this->files)['urls']['s'] ?? null, 'missing' => $one->missing(), 'step' => $one->gaps()[0]['step'] ?? 'check', 'fromCrm' => $one->fromCrm(),
                ];
            })->all());
    }

    public function soldFor(int $id): ?int
    {
        return Listing::query()->find($id)?->sold_price;
    }

    public function shopRent(int $id): ?int
    {
        $home = Listing::query()->find($id);

        // Most write the rent for a year. When only the weekly one is there, it counts 52 times.
        return $home === null || ! $home->is_rental || $home->kind !== Kind::Commercial ? null : (int) ($home->terms['rent_year'] ?? $home->rent_week * 52);
    }

    public function value(int $id): ?int
    {
        $home = Listing::query()->find($id);
        $value = $home?->is_rental ? $home->rent_week : $home?->price;

        return $value === 0 ? null : $value;
    }

    public function addresses(array $ids): array
    {
        return Listing::query()->whereKey($ids)->get()->mapWithKeys(fn (Listing $one): array => [$one->id => $one->address()])->all();
    }

    public function places(array $ids): array
    {
        return Listing::query()->whereKey($ids)->get()->mapWithKeys(fn (Listing $one): array => [$one->id => blank($one->street) || blank($one->suburb) ? null : self::placeOf($one->only(['unit', 'street_number', 'street', 'suburb', 'state', 'postcode']), $one->is_rental)])->all();
    }

    /** @param array<string, mixed> $address */
    public static function placeOf(array $address, bool $rental): string
    {
        return mb_substr(Str::lower("{$address['state']}|{$address['postcode']}|".trim((string) $address['suburb'])).'|'.Listings::place(Arr::only($address, ['unit', 'street_number', 'street'])).'|'.($rental ? 'rent' : 'sale'), 0, 250);
    }

    public function isLive(int $id): bool
    {
        return in_array(Listing::query()->find($id)?->status->value, [...Status::live(), Status::Sold->value], true);
    }

    public function isUnderOffer(int $id): bool
    {
        return Listing::query()->find($id)?->status === Status::UnderOffer;
    }

    public function relist(int $id, string $package, User $by, bool $early = false): void
    {
        $this->listings->publish(Listing::query()->lockForUpdate()->findOrFail($id), $package, $early, $by);
    }

    public function letGo(int $id, bool $takeOff): void
    {
        $home = Listing::query()->lockForUpdate()->find($id);

        if ($home === null || $home->status === Status::Sold) {
            return;
        }

        $this->listings->save($home, ['package' => null, ...($takeOff && in_array($home->status->value, Status::live(), true) ? ['status' => Status::OffMarket] : [])], null);
    }
}
