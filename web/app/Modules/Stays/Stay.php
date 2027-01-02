<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A home for a holiday. SRE advertises it. Booking and money are between the guest and the owner.
 *
 * @property int $id
 * @property int $user_id
 * @property string $slug
 * @property string $status draft, waiting, more, live, unpaid or off
 * @property string|null $title
 * @property string|null $about
 * @property string|null $kind
 * @property bool $is_room
 * @property string|null $unit
 * @property string|null $street_number
 * @property string|null $street
 * @property string|null $suburb
 * @property string|null $state
 * @property string|null $postcode
 * @property int|null $guests
 * @property int|null $bedrooms
 * @property int|null $beds
 * @property int|null $baths
 * @property int|null $cars
 * @property list<string> $features
 * @property array<string, string> $distances what is near by => how far, in the words of the owner
 * @property array<int|string, int> $prices
 * @property bool $asks_longer
 * @property int|null $cleaning
 * @property int|null $bond
 * @property int $min_nights
 * @property string|null $pays
 * @property int|null $part
 * @property bool $pay_at_home guests may pay when they arrive
 * @property string|null $early_from
 * @property int|null $early_price dollars
 * @property string|null $late_until
 * @property int|null $late_price dollars
 * @property int|null $now_off
 * @property string|null $cancel
 * @property string|null $cancel_words
 * @property string|null $site_link
 * @property string|null $pay_link
 * @property array{site_link: string|null, pay_link: string|null}|null $next_links
 * @property string $arrive
 * @property string $leave
 * @property string|null $house_rules
 * @property string|null $registration
 * @property string|null $video
 * @property string|null $tour
 * @property array{way?: string, door?: string, wifi?: string, tips?: string, out?: string}|null $guide for guests with a confirmed stay
 * @property string|null $private_notes
 * @property string|null $right
 * @property list<array{path: string, name: string, mime: string, size: int}> $proof
 * @property string|null $reason
 * @property CarbonImmutable|null $featured_until
 * @property CarbonImmutable|null $boosted_until
 * @property int $boost dollars on top of the fee
 * @property string|null $calendar_key
 * @property string|null $near_lat
 * @property string|null $near_lng
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $decided_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $live_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 * @property-read Collection<int, Photo> $photos
 */
final class Stay extends Model
{
    /** What the owner writes, and the form shows again. */
    public const ABOUT = ['title', 'about', 'kind', 'is_room', 'unit', 'street_number', 'street', 'suburb', 'state', 'postcode', 'guests', 'bedrooms', 'beds', 'baths', 'cars', 'features', 'distances', 'prices', 'asks_longer', 'cleaning', 'bond', 'min_nights', 'pays', 'pay_at_home', 'part', 'now_off', 'cancel', 'cancel_words', 'site_link', 'pay_link', 'arrive', 'leave', 'early_from', 'early_price', 'late_until', 'late_price', 'house_rules', 'registration', 'video', 'tour', 'private_notes', 'right'];

    /** Who the home is, as SRE checked it. */
    public const ADDRESS = ['unit', 'street_number', 'street', 'suburb', 'state', 'postcode'];

    public const LEAST_PHOTOS = 5;

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'is_room' => false, 'features' => '[]', 'distances' => '{}', 'prices' => '{}', 'asks_longer' => false, 'min_nights' => 1, 'arrive' => '15:00', 'leave' => '10:00', 'proof' => '[]'];

    protected function casts(): array
    {
        return ['is_room' => 'boolean', 'asks_longer' => 'boolean', 'pay_at_home' => 'boolean', 'features' => 'array', 'distances' => 'array', 'prices' => 'array', 'next_links' => 'array', 'proof' => 'array', 'private_notes' => 'encrypted', 'guide' => 'encrypted:array', 'featured_until' => 'immutable_date', 'boosted_until' => 'immutable_date', 'sent_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'live_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Photo, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Block, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(Block::class);
    }

    public function isFeatured(): bool
    {
        return $this->featured_until !== null && $this->featured_until->greaterThan(Nights::today());
    }

    /** What the owner adds to the fee now, in dollars. More stands higher. */
    public function lift(): int
    {
        return $this->boosted_until !== null && $this->boosted_until->greaterThan(Nights::today()) ? $this->boost : 0;
    }

    public function address(): string
    {
        $street = trim(($this->unit ? "{$this->unit}/" : '').trim("{$this->street_number} {$this->street}"));

        return implode(', ', array_filter([$street, trim("{$this->suburb} {$this->state} {$this->postcode}")]));
    }

    public function name(): string
    {
        return $this->title ?? ($this->address() ?: 'New stay');
    }

    public function needsNumber(): bool
    {
        return in_array($this->state, array_map(trim(...), explode(',', (string) app(Settings::class)->get('stays.number-states'))), true);
    }

    /** @return array<string, list<string>> what is still needed before SRE can look at it, by step of the form */
    public function missing(): array
    {
        $photos = $this->photos->count();

        return array_filter([
            'place' => array_keys(array_filter(['the name' => $this->title === null, 'the kind of home' => $this->kind === null, 'the address' => $this->street === null || $this->street_number === null || $this->postcode === null, 'the number of guests' => $this->guests === null, 'the beds' => $this->beds === null, 'a few words about it' => mb_strlen((string) $this->about) < 50])),
            'photos' => $photos < self::LEAST_PHOTOS ? [(self::LEAST_PHOTOS - $photos).' more '.(self::LEAST_PHOTOS - $photos === 1 ? 'photo' : 'photos')] : [],
            'features' => $this->features === [] ? ['what the home has'] : [],
            'price' => array_keys(array_filter(['the price for a night' => ! isset($this->prices[max(1, $this->min_nights)]) && ! isset($this->prices[1])])),
            'rules' => array_keys(array_filter(['what happens when they cancel' => $this->cancel === null || $this->cancel === 'own' && blank($this->cancel_words)])),
            'check' => array_keys(array_filter(['your right to let it' => $this->right === null, 'a paper that shows it' => $this->proof === [], 'the registration number' => $this->needsNumber() && blank($this->registration)])),
        ]);
    }
}
