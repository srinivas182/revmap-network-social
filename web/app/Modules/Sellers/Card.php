<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Property Card: a private record of a home, which can become a listing.
 *
 * @property int $id
 * @property int $user_id
 * @property string $kind
 * @property string $category
 * @property string|null $unit
 * @property string $street_number
 * @property string $street
 * @property string $suburb
 * @property string $state
 * @property string $postcode
 * @property int|null $beds
 * @property int|null $baths
 * @property int|null $cars
 * @property int|null $land_m2
 * @property int|null $hope
 * @property string $sell_when
 * @property string|null $way
 * @property int|null $listing_id
 * @property array{state: string, version: int, words: list<string>, at: string}|null $steps
 * @property array<string, int|float> $costs
 * @property bool $is_rental the owner rents it out, always through an agent
 * @property int|null $rent a week, and a year for a commercial property
 * @property CarbonImmutable|null $free_on
 * @property bool $is_for_other an agent keeps it for an owner who has not said yes
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, Proof> $proofs
 * @property-read Collection<int, Ask> $asks
 * @property-read User $user
 */
final class Card extends Model
{
    public const ADDRESS = ['unit', 'street_number', 'street', 'suburb', 'state', 'postcode'];

    public const HOME = ['kind', 'category', 'unit', 'street_number', 'street', 'suburb', 'state', 'postcode', 'beds', 'baths', 'cars', 'land_m2'];

    protected $table = 'property_cards';

    protected $guarded = [];

    protected $attributes = ['kind' => 'residential', 'unit' => null, 'beds' => null, 'baths' => null, 'cars' => null, 'land_m2' => null, 'hope' => null, 'sell_when' => 'unsure', 'way' => null, 'listing_id' => null, 'steps' => null, 'costs' => '{}', 'is_for_other' => false, 'is_rental' => false, 'rent' => null, 'free_on' => null];

    protected function casts(): array
    {
        return ['beds' => 'integer', 'baths' => 'integer', 'cars' => 'integer', 'land_m2' => 'integer', 'hope' => 'integer', 'steps' => 'array', 'costs' => 'array', 'is_for_other' => 'boolean', 'is_rental' => 'boolean', 'rent' => 'integer', 'free_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /** @return HasMany<Proof, $this> */
    public function proofs(): HasMany
    {
        return $this->hasMany(Proof::class)->latest('id');
    }

    /** @return HasMany<Ask, $this> */
    public function asks(): HasMany
    {
        return $this->hasMany(Ask::class)->latest('id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function address(): string
    {
        return ($this->unit ? "{$this->unit}/" : '')."{$this->street_number} {$this->street}, {$this->suburb} {$this->state} {$this->postcode}";
    }

    public function isProved(): bool
    {
        return $this->proofs->first()?->status === 'ok';
    }

    /** @return array<string, mixed> what a listing needs, so nothing is typed twice */
    public function forListing(): array
    {
        if (! $this->is_rental) {
            return [...$this->only(self::HOME), 'price' => $this->hope];
        }

        $isYear = $this->kind === 'commercial';

        return [
            ...$this->only(self::HOME), 'available_on' => $this->free_on, 'rent_week' => $this->rentWeek(), ...($isYear && $this->rent !== null ? ['terms' => ['rent_year' => $this->rent]] : []),
        ];
    }

    /** In dollars. */
    public function rentWeek(): ?int
    {
        return $this->rent === null ? null : ($this->kind === 'commercial' ? max(1, (int) round($this->rent / 52)) : $this->rent);
    }

    /** What the owner does with the home, in the words of a message: "sell" or "rent out". */
    public function verb(): string
    {
        return $this->is_rental ? 'rent out' : 'sell';
    }
}
