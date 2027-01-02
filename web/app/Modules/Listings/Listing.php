<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\OwnerGate;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $agent_id
 * @property int|null $created_by
 * @property string|null $external_id
 * @property string|null $source
 * @property CarbonImmutable|null $source_modified_at
 * @property string|null $source_hash
 * @property Kind $kind
 * @property bool $is_rental
 * @property string|null $category
 * @property Status $status
 * @property CarbonImmutable|null $held_at SRE took it off the site
 * @property string|null $held_why
 * @property string|null $unit
 * @property string|null $street_number
 * @property string|null $street
 * @property string|null $suburb
 * @property string|null $state
 * @property string|null $postcode
 * @property bool $show_address
 * @property int|null $price
 * @property string|null $price_text
 * @property bool $show_price
 * @property bool $show_costs buyers see what it costs to buy this home
 * @property int|null $rent_week
 * @property int|null $bond
 * @property CarbonImmutable|null $available_on
 * @property int|null $beds
 * @property int|null $baths
 * @property int|null $cars
 * @property int|null $land_m2
 * @property int|null $building_m2
 * @property array<string, int|float>|null $rooms see Contracts\Rooms
 * @property bool|null $is_new a new home, or one that somebody lived in; null when nobody said it
 * @property string|null $headline
 * @property string|null $description
 * @property list<string> $features
 * @property string|null $authority
 * @property CarbonImmutable|null $auction_at
 * @property array<string, mixed>|null $terms see Terms
 * @property int|null $sold_price
 * @property bool $show_sold_price
 * @property CarbonImmutable|null $sold_on
 * @property string|null $video_url
 * @property string|null $tour_url
 * @property array{name?: string, email?: string, phone?: string}|null $crm_agent
 * @property list<string> $notes
 * @property string|null $package
 * @property int|null $bonus
 * @property bool $by_owner the owner sells it without an agent, and agent_id is the owner
 * @property list<int> $with_agents colleagues who sell it together with the agent
 * @property array{place: string, path: string, name: string, on: string, source?: string}|null $guide the price guide as a PDF
 * @property int|null $pay_by the seller whom the agent asked to pay
 * @property string|null $crm_status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, Media> $media
 * @property-read Collection<int, Visit> $visits
 * @property-read Collection<int, ListingEvent> $events
 * @property-read User|null $agent
 */
final class Listing extends Model
{
    /** How people shorten a street, and how they write out a state. */
    private const SHORT = ['rd' => 'Road', 'av' => 'Ave', 'cres' => 'Cr', 'pde' => 'Parade', 'hwy' => 'Highway', 'victoria' => 'VIC', 'queensland' => 'QLD', 'tasmania' => 'TAS'];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'is_rental' => false, 'features' => '[]', 'notes' => '[]', 'show_address' => true, 'show_price' => true, 'show_costs' => true, 'show_sold_price' => true, 'held_at' => null, 'held_why' => null, 'by_owner' => false, 'pay_by' => null, 'with_agents' => '[]', 'guide' => null, 'terms' => null];

    protected function casts(): array
    {
        return [
            'kind' => Kind::class, 'status' => Status::class, 'is_rental' => 'boolean', 'show_address' => 'boolean', 'show_price' => 'boolean', 'show_costs' => 'boolean', 'show_sold_price' => 'boolean', 'by_owner' => 'boolean',
            'features' => 'array', 'with_agents' => 'array', 'guide' => 'array', 'terms' => 'array', 'notes' => 'array', 'crm_agent' => 'array', 'source_modified_at' => 'immutable_datetime', 'auction_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime',
            'available_on' => 'immutable_date', 'sold_on' => 'immutable_date', 'held_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
            'price' => 'integer', 'rent_week' => 'integer', 'bond' => 'integer', 'beds' => 'integer', 'baths' => 'integer', 'cars' => 'integer', 'is_new' => 'boolean', 'land_m2' => 'integer', 'building_m2' => 'integer', 'rooms' => 'array', 'sold_price' => 'integer', 'bonus' => 'integer',
        ];
    }

    /** @return HasMany<Media, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Visit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class)->orderBy('starts_at');
    }

    /** @return HasMany<ListingEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ListingEvent::class)->latest('id');
    }

    /**
     * Finds a home by any part of its address, in any order: "VIC 3224", "Bay Road Geelong" or "2/14 Bay Rd, Geelong VIC 3220".
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function matching(Builder $query, string $search): void
    {
        $words = array_slice(array_filter((array) preg_split('/[\s,\/]+/u', $search)), 0, 10);

        foreach ($words as $word) {
            $word = self::SHORT[mb_strtolower((string) $word)] ?? (string) $word;
            $query->whereRaw("concat_ws(' ', unit, street_number, street, suburb, state, postcode, headline, external_id) ilike ?", ['%'.addcslashes($word, '%_\\').'%']);
        }
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /**
     * The only way pages may find listings: an agent sees their own, an agency
     * and its staff see the agency's, an owner without an agent their own home. Anyone else sees none.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, User $user, ?RoleContext $role): void
    {
        match (true) {
            $role?->role === Role::Agent, $role?->role === Role::PropertyManager => $query->where(fn (Builder $some) => $some->where('agent_id', $user->id)->orWhereJsonContains('with_agents', $user->id))->where('agency_id', $role->agencyId)->where('by_owner', false),
            $role?->role === Role::Seller => $query->where('agent_id', $user->id)->where('by_owner', true),
            in_array($role?->role, [Role::Agency, Role::Staff], true) && $role->agencyId !== null => $query->where('agency_id', $role->agencyId),
            default => $query->whereRaw('false'),
        };
    }

    public function fromCrm(): bool
    {
        return $this->external_id !== null;
    }

    public function address(): string
    {
        $street = trim(($this->unit ? "{$this->unit}/" : '').trim("{$this->street_number} {$this->street}"));

        return implode(', ', array_filter([$street, trim("{$this->suburb} {$this->state} {$this->postcode}")]));
    }

    public function priceLabel(): string
    {
        if ($this->is_rental && $this->rent_week !== null) {
            return match (true) {
                isset($this->terms['rent_year']) => '$'.number_format((int) $this->terms['rent_year']).' per year',
                ($this->terms['show'] ?? null) === 'month' => '$'.number_format(Terms::month($this->rent_week)).' per month',
                default => '$'.number_format($this->rent_week).' per week',
            };
        }

        // A CRM can send the price as plain numbers in the box for words.
        $words = trim((string) $this->price_text);

        // Numbers without a dollar sign, such as 900000-950000, get one.
        if (preg_match('/^(\d{4,9})(?:\s*(?:-|to)\s*(\d{4,9}))?$/', $words, $sums) === 1) {
            $words = implode(' to ', array_map(fn (string $sum): string => '$'.number_format((int) $sum), array_slice($sums, 1)));
        }

        return $words ?: ($this->show_price && $this->price !== null && $this->price > 0 ? '$'.number_format($this->price) : ($this->by_owner ? 'Contact owner' : 'Contact agent'));
    }

    /** @return list<string> what is still needed before it can be published */
    public function missing(): array
    {
        $needs = array_column($this->gaps(), 'words');

        return $this->by_owner ? [...$needs, ...app(OwnerGate::class)->missing((int) $this->id, $this->state)] : $needs;
    }

    /**
     * What is still needed, with the box where it goes, so the page can bring a person there.
     *
     * @return list<array{field: string, step: string, words: string}>
     */
    public function gaps(): array
    {
        $photos = $this->photosNeeded();
        $all = [
            ['street', 'address', 'The street, suburb, state and postcode', ! (($this->street || ! $this->show_address) && $this->suburb && $this->state && $this->postcode)],
            ['category', 'details', 'The type of property', ! $this->category],
            ['beds', 'details', 'Bedrooms and bathrooms', $this->kind->hasRooms() && ($this->beds === null || $this->baths === null || ($this->beds === 0 && ! $this->fromCrm() && in_array($this->category, self::WITH_BEDROOM, true)))],
            ['land_m2', 'details', 'The land size', $this->needsLand() && ! $this->land_m2],
            ['building_m2', 'details', 'The building size', $this->needsBuilding() && ! $this->building_m2],
            ['photos', 'photos', $photos === 1 ? 'One photo or more' : "{$photos} photos or more", $this->media->filter(fn (Media $one): bool => $one->kind === 'photo' && $one->status !== 'failed')->count() < $photos],
            ['headline', 'words', 'A headline', ! $this->headline],
            ['description', 'words', 'A description of 20 words or more', str_word_count((string) $this->description) < 20],
            ['rent_week', 'price', $this->kind === Kind::Commercial ? 'The yearly rent' : 'The weekly rent', $this->is_rental && $this->rent_week === null],
            // Buyers can filter by price, and the package depends on it. The page can still say Contact agent.
            ['price', 'price', 'The price. You choose if buyers see it', ! $this->is_rental && $this->price === null && ! ($this->fromCrm() && $this->price_text)],
            ['guide', 'price', 'The price guide (Statement of Information), as a PDF', $this->guide === null && ! $this->fromCrm() && $this->needsGuide()],
        ];

        return array_values(array_map(fn (array $one): array => ['field' => $one[0], 'step' => $one[1], 'words' => $one[2]], array_filter($all, fn (array $one): bool => $one[3])));
    }

    /** In Victoria an agent shows a Statement of Information for a home for sale. An owner who sells alone does not need one (Wes, 2 January 2027). */
    public function needsGuide(): bool
    {
        return $this->state === 'VIC' && $this->kind === Kind::Residential && ! $this->is_rental && ! $this->by_owner && (bool) app(Settings::class)->get('listings.guide-needed');
    }

    /** A unit has no land of its own. A CRM decides for itself. */
    private function needsLand(): bool
    {
        return $this->kind === Kind::Land || (! $this->fromCrm() && ($this->kind === Kind::Rural || ($this->kind === Kind::Residential && in_array($this->category, ['House', 'Duplex', 'Acreage'], true))));
    }

    /** Offices and shops are let and sold by the square metre. */
    private function needsBuilding(): bool
    {
        return ! $this->fromCrm() && $this->kind === Kind::Commercial && ! in_array($this->category, ['Land / Development', 'Commercial farming'], true);
    }

    /** One large photo and three beside it. A CRM decides for itself. */
    public function photosNeeded(): int
    {
        return $this->fromCrm() ? 1 : max(1, (int) app(Settings::class)->get('listings.photos'));
    }

    /** Sold is final. The page stays as it was on the day of the sale. */
    /** A house has a bedroom. A studio, a flat or a shed that was made a home may have none. */
    private const WITH_BEDROOM = ['House', 'Townhouse', 'Villa', 'Duplex', 'Terrace', 'Acreage'];

    public const SOLD = 'This home is sold. A sold home cannot be changed or put on the market again.';

    public const LET = 'This home is let, so this listing is finished. Make a new listing to rent it out again.';

    /** Nothing about it changes any more. A CRM may still say that its own listing is back. */
    public function isFinished(): bool
    {
        return in_array($this->status, [Status::Sold, Status::Let], true);
    }

    public function finished(): string
    {
        return $this->status === Status::Let ? self::LET : self::SOLD;
    }

    /** Off the market: it can be read, and not changed. */
    public function isPutAway(): bool
    {
        return in_array($this->status, [Status::Withdrawn, Status::OffMarket], true);
    }

    /** People can see it. The one place that decides it. */
    /** Only for people with a key. */
    public function isEarly(): bool
    {
        return $this->status === Status::EarlyAccess && $this->held_at === null;
    }

    public function isShown(): bool
    {
        return $this->status->isPublic() && $this->held_at === null;
    }
}
