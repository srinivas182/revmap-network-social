<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\People\Contracts\AgencyDirectory;

final class OpenHomes implements PublicHomes
{
    private const PHOTOS = 6;

    public function __construct(private readonly AgencyDirectory $directory, private readonly FileStore $files) {}

    public function find(int $id): ?PublicHome
    {
        $home = Listing::query()->with(['media' => fn ($media) => $media->where('kind', 'photo')->where('status', 'ready'), 'agent:id,name'])->find($id);

        if ($home === null || ! $home->status->isPublic() || ! $home->suburb || ! $home->state || ! $home->postcode) {
            return null;
        }

        $sold = $home->status === Status::Sold;
        $market = match (true) {
            $sold => 'sold', $home->status === Status::Let => 'let', $home->is_rental => 'rent', default => 'buy',
        };
        $price = $sold ? ($home->show_sold_price ? $home->sold_price : null) : ($home->is_rental ? $home->rent_week : $home->price);
        $agency = $home->agency_id === null ? null : ($this->directory->names([$home->agency_id])[$home->agency_id] ?? null);
        $agent = $home->agent->name ?? $home->crm_agent['name'] ?? null;
        $visit = $home->visits()->where('ends_at', '>', now())->first();

        return new PublicHome(
            $home->id, $market, $home->status->value, $home->kind->value, $home->category ?? 'Other', $price === 0 ? null : $price, $home->beds, $home->baths, $home->cars, $home->land_m2,
            $home->show_address ? $home->unit : null, $home->show_address ? $home->street_number : null, $home->show_address ? $home->street : null, $home->suburb, $home->state, $home->postcode,
            $home->features, trim("{$home->headline} {$home->description}"), $visit?->starts_at->toIso8601String(), ($home->published_at ?? $home->created_at)->toIso8601String(),
            [
                'id' => $home->id, 'address' => $home->show_address ? $home->address() : trim("{$home->suburb} {$home->state} {$home->postcode}"), 'suburb' => $home->suburb,
                'price' => $sold ? ($price ? 'Sold $'.number_format($price) : 'Sold') : $home->priceLabel(), 'status' => $home->status->value, 'statusLabel' => $home->status->label(), 'headline' => $home->headline,
                'beds' => $home->beds, 'baths' => $home->baths, 'cars' => $home->cars, 'land' => $home->land_m2, 'kind' => $home->category,
                'agency' => $agency ?? $agent ?? 'Private seller', 'agent' => $agent, 'bonus' => $home->bonus,
                'photos' => array_values(array_filter($home->media->take(self::PHOTOS)->map(fn (Media $one): ?string => $one->toView($this->files)['urls']['m'] ?? null)->all())), 'photoCount' => $home->media->count(),
            ],
        );
    }

    public function after(int $id, int $most): array
    {
        return array_values(Listing::query()->toBase()->where('id', '>', $id)->whereIn('status', array_map(fn (Status $one): string => $one->value, array_filter(Status::cases(), fn (Status $one): bool => $one->isPublic())))->orderBy('id')->limit($most)->pluck('id')->all());
    }
}
