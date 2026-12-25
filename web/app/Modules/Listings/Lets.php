<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Contracts\RentHomes;
use App\Platform\Roles\RoleContext;

final readonly class Lets implements RentHomes
{
    public function __construct(private FileStore $files) {}

    public function of(User $user, ?RoleContext $role): array
    {
        $homes = Listing::query()->ownedBy($user, $role)->with('media')->where('is_rental', true)->where(fn ($any) => $any->whereIn('status', Status::live())->orWhere(fn ($one) => $one->whereNotIn('status', [Status::Draft->value])->where('updated_at', '>', now()->subDays(60))))->orderByDesc('published_at')->limit(1000)->get();

        return $homes->mapWithKeys(fn (Listing $one): array => [$one->id => ['address' => $one->address() ?: 'No address yet', 'price' => $one->priceLabel(), 'status' => $one->status->value, 'statusLabel' => $one->status->label(), 'photo' => $one->media->first(fn (Media $media): bool => $media->kind === 'photo' && $media->status === 'ready')?->toView($this->files)['urls']['m'] ?? null]])->all();
    }
}
