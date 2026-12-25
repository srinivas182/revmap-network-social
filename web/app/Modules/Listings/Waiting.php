<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Builder;

final class Waiting implements HomesToPublish
{
    public function __construct(private readonly FileStore $files) {}

    public function waiting(User $user, ?RoleContext $role, ?array $ids = null): array
    {
        return array_values(Listing::query()->where(fn (Builder $any) => $any->where(fn (Builder $own) => $own->ownedBy($user, $role))->when($role?->role === Role::Seller, fn (Builder $asked) => $asked->orWhere('pay_by', $user->id)))->whereNull('package')->where('status', Status::Draft->value)->when($ids !== null, fn ($query) => $query->whereKey($ids))
            ->with(['media' => fn ($media) => $media->where('kind', 'photo')->where('status', '<>', 'failed')])->latest('id')->limit(200)->get()->map(function (Listing $one): array {
                $value = $one->is_rental ? $one->rent_week : $one->price;

                return [
                    'id' => $one->id, 'address' => $one->address() ?: 'No address yet', 'rental' => $one->is_rental, 'kind' => $one->kind->value, 'kindLabel' => $one->category ?? $one->kind->label(), 'value' => $value === 0 ? null : $value, 'price' => $one->priceLabel(),
                    'photo' => $one->media->first(fn (Media $photo): bool => $photo->status === 'ready')?->toView($this->files)['urls']['s'] ?? null, 'missing' => $one->missing(), 'fromCrm' => $one->fromCrm(),
                ];
            })->all());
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
}
