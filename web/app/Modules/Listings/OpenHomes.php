<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Contracts\EarlyDoor;
use App\Modules\Listings\Contracts\HomeFeatures;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\Rooms;
use App\Modules\Listings\Contracts\TypedAddress;
use App\Modules\People\Contracts\PublicPeople;
use Illuminate\Support\Str;

final class OpenHomes implements PublicHomes
{
    private const PHOTOS = 6;

    public function __construct(private readonly PublicPeople $people, private readonly FileStore $files, private readonly EarlyDoor $door) {}

    /** People see it, or this signed-in person has a key. A job in the background is nobody, so it sees only what is public. */
    private function mayShow(Listing $home): bool
    {
        return $home->isShown() || ($home->isEarly() && $this->door->mayOpen($home->id, is_numeric($me = auth()->id()) ? (int) $me : null));
    }

    public function find(int $id): ?PublicHome
    {
        $home = Listing::query()->with(['media' => fn ($media) => $media->where('kind', 'photo')->where('status', 'ready'), 'agent:id,name'])->find($id);

        return $home === null || ! $this->mayShow($home) ? null : $this->describe($home);
    }

    public function at(string $address): ?int
    {
        $words = TypedAddress::words($address);
        $code = preg_match('/\b(\d{4})\W*$/', $address, $found) === 1 ? $found[1] : null;

        if (preg_match('/\d/', $words) !== 1) {
            return null;
        }

        return Listing::query()->where('show_address', true)->whereNotNull(['street', 'suburb'])->whereRaw("? like '% ' || lower(suburb)", [$words])->when($code !== null, fn ($query) => $query->where('postcode', $code))
            ->orderByDesc('id')->limit(3000)->get()->first(fn (Listing $one): bool => $one->isShown() && TypedAddress::same("{$one->unit} {$one->street_number} {$one->street} {$one->suburb}", $words))?->id;
    }

    public function early(int $id): ?PublicHome
    {
        $home = Listing::query()->with(['media' => fn ($media) => $media->where('kind', 'photo')->where('status', 'ready'), 'agent:id,name'])->find($id);

        return $home?->isEarly() ? $this->describe($home) : null;
    }

    public function allEarly(int $most): array
    {
        return array_values(array_filter(Listing::query()->with(['media' => fn ($media) => $media->where('kind', 'photo')->where('status', 'ready'), 'agent:id,name'])->where('status', Status::EarlyAccess->value)->whereNull('held_at')->orderByDesc('published_at')->limit($most)->get()->map($this->describe(...))->all()));
    }

    private function describe(Listing $home): ?PublicHome
    {
        if (! $home->suburb || ! $home->state || ! $home->postcode) {
            return null;
        }

        $sold = $home->status === Status::Sold;
        $market = match (true) {
            $sold => 'sold', $home->status === Status::Let => 'let', $home->is_rental => 'rent', default => 'buy',
        };
        $price = $sold ? ($home->show_sold_price ? $home->sold_price : null) : ($home->is_rental ? $home->rent_week : $home->price);
        $agency = $home->agency_id === null ? null : ($this->people->agencies([$home->agency_id])[$home->agency_id] ?? null);
        $person = $home->agent_id === null || $home->by_owner ? null : ($this->people->agents([$home->agent_id])[$home->agent_id] ?? null);
        $agent = $home->by_owner ? null : ($person['name'] ?? $home->crm_agent['name'] ?? null);
        $visit = $home->visits()->where('ends_at', '>', now())->first();

        return new PublicHome(
            $home->id, $market, $home->status->value, $home->kind->value, $home->category ?? 'Other', $price === 0 ? null : $price, $home->beds, $home->baths, $home->cars, $home->land_m2,
            $home->show_address ? $home->unit : null, $home->show_address ? $home->street_number : null, $home->show_address ? $home->street : null, $home->suburb, $home->state, $home->postcode,
            $home->features, trim("{$home->headline} {$home->description}"), $visit?->starts_at->toIso8601String(), ($home->published_at ?? $home->created_at)->toIso8601String(),
            [
                'id' => $home->id, 'address' => $home->show_address ? $home->address() : trim("{$home->suburb} {$home->state} {$home->postcode}"), 'suburb' => $home->suburb,
                'price' => $sold ? ($price ? 'Sold $'.number_format($price) : 'Sold') : $home->priceLabel(), 'status' => $home->status->value, 'statusLabel' => $home->status->label(), 'headline' => $home->headline,
                'beds' => $home->beds, 'baths' => $home->baths, 'cars' => $home->cars, 'land' => $home->land_m2, 'kind' => $home->category,
                'agency' => $agency['name'] ?? $agent ?? ($home->by_owner ? 'For sale by the owner' : 'Private seller'), 'agencyLogo' => $agency['logo'] ?? null, 'colour' => $agency['colour'] ?? null, 'agent' => $agent, 'agentPhoto' => $person['photo'] ?? null, 'bonus' => $home->bonus, 'slug' => self::slug($home),
                'photos' => array_values(array_filter($home->media->take(self::PHOTOS)->map(fn (Media $one): ?string => $one->toView($this->files)['urls']['m'] ?? null)->all())), 'photoCount' => $home->media->count(), 'guide' => $home->guide !== null && ! $home->is_rental && ! $sold,
            ],
            $person['id'] ?? null, $agency['id'] ?? null, $home->sold_on?->toDateString(), $home->by_owner ? $home->agent_id : null, $home->by_owner || $home->with_agents === [] ? [] : array_keys($this->people->agents($home->with_agents)),
            $home->building_m2, $home->auction_at !== null || strtolower((string) $home->authority) === 'auction', $home->is_new,
        );
    }

    public function page(int $id): ?array
    {
        $home = Listing::query()->with(['media' => fn ($media) => $media->where('status', 'ready'), 'visits'])->find($id);

        if ($home === null || ! $this->mayShow($home) || ! $home->suburb || ! $home->state || ! $home->postcode) {
            return null;
        }

        $rental = $home->is_rental;
        $sold = in_array($home->status, [Status::Sold, Status::Let], true);

        return [
            'slug' => self::slug($home), 'costs' => $home->show_costs, 'isNew' => $home->is_new, 'kind' => $home->kind->value, 'rental' => $rental, 'ended' => $sold, 'description' => $home->description, 'features' => $home->features, 'groups' => HomeFeatures::sort($home->features), 'rooms' => [...Rooms::said($home->rooms), ...Terms::said($home)], 'building' => $home->building_m2,
            'media' => $home->media->map(fn (Media $one): array => $one->toView($this->files))->values()->all(), 'video' => $home->video_url, 'tour' => $home->tour_url,
            'visits' => $sold ? [] : $home->visits->filter(fn (Visit $one): bool => $one->ends_at->isFuture())->map(fn (Visit $one): array => ['id' => $one->id, 'start' => $one->starts_at->toIso8601String(), 'end' => $one->ends_at->toIso8601String()])->values()->all(),
            'auction' => ! $sold && $home->auction_at?->isFuture() ? $home->auction_at->toIso8601String() : null, 'bond' => $rental ? $home->bond : null, 'available' => $rental && ! $sold ? $home->available_on?->toDateString() : null, 'soldOn' => $home->sold_on?->toDateString(),
            'phone' => $home->crm_agent['phone'] ?? null, 'guide' => $home->guide === null || $rental || $sold ? null : ['link' => $this->files->url($home->guide['place'], $home->guide['path']), 'on' => $home->guide['on']], 'byOwner' => $home->by_owner, 'changed' => $home->updated_at->toIso8601String(), 'published' => $home->published_at?->toIso8601String(),
        ];
    }

    /** Such as 12-sample-street-lara-vic-3212-481. The number at the end finds the home, so old links keep working. */
    private static function slug(Listing $home): string
    {
        return Str::slug($home->show_address ? str_replace('/', ' ', $home->address()) : "{$home->category} {$home->suburb} {$home->state} {$home->postcode}")."-{$home->id}";
    }

    public function after(int $id, int $most): array
    {
        return array_values(Listing::query()->toBase()->where('id', '>', $id)->whereNull('held_at')->whereIn('status', array_map(fn (Status $one): string => $one->value, array_filter(Status::cases(), fn (Status $one): bool => $one->isPublic())))->orderBy('id')->limit($most)->pluck('id')->all());
    }
}
