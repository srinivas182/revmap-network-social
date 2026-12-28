<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Platform\Support\PhoneNumber;
use App\Platform\Support\PublicWebsite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * @property int $id
 * @property int|null $user_id
 * @property Spot $spot
 * @property string $postcode
 * @property string $category
 * @property string $business
 * @property string $title
 * @property string|null $words
 * @property string|null $website
 * @property string|null $phone
 * @property string|null $licence
 * @property array{place: string, path: string, width: int, height: int}|null $picture
 * @property string $status
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property CarbonImmutable|null $paused_at
 * @property CarbonImmutable|null $held_until
 * @property string|null $reason
 * @property int|null $paid
 * @property bool $quote_only
 * @property int $months
 * @property array{title: string, words: string|null, website: string|null, phone: string|null, licence: string|null, offer?: string|null, offer_until?: string|null, picture: array{place: string, path: string, width: int, height: int}|null}|null $change waits for SRE
 * @property bool $is_resting the owner stopped it for now; the days go on
 * @property string|null $campaign the same for one advert in many postcodes
 * @property string|null $offer
 * @property CarbonImmutable|null $offer_until
 * @property bool $renews
 * @property int|null $renews_of the advert it goes on from
 * @property int|null $renew_price cents, as the person was told
 * @property CarbonImmutable|null $renew_tried_at
 * @property CarbonImmutable|null $reminded_at
 * @property Carbon|null $updated_at
 */
final class Advert extends Model
{
    /** Real estate is not here on purpose: no agency ever sees a rival's advert on its own listing. */
    public const CATEGORIES = ['Home loans', 'Building inspections', 'Conveyancing', 'Moving', 'Plumbing', 'Electrical', 'Cleaning', 'Painting', 'Gardening', 'Building and renovation', 'Flooring', 'Furniture', 'Solar', 'Security', 'Insurance', 'Pest control', 'Pools', 'Storage', 'Local shop or cafe', 'Health and fitness', 'Childcare', 'Other local service'];

    /** Trades that must show a licence number. */
    public const LICENSED = ['Plumbing', 'Electrical', 'Building and renovation', 'Building inspections', 'Pest control', 'Home loans', 'Security'];

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'words' => null, 'website' => null, 'phone' => null, 'licence' => null, 'picture' => null, 'status' => 'waiting', 'paused_at' => null, 'held_until' => null, 'reason' => null, 'months' => 1, 'paid' => null, 'quote_only' => false, 'reminded_at' => null, 'change' => null, 'is_resting' => false, 'campaign' => null, 'offer' => null, 'offer_until' => null, 'renews' => false, 'renews_of' => null, 'renew_price' => null, 'renew_tried_at' => null];

    protected function casts(): array
    {
        return ['spot' => Spot::class, 'months' => 'integer', 'paid' => 'integer', 'quote_only' => 'boolean', 'change' => 'array', 'is_resting' => 'boolean', 'offer_until' => 'immutable_date', 'renews' => 'boolean', 'renew_price' => 'integer', 'renew_tried_at' => 'immutable_datetime', 'picture' => 'array', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'paused_at' => 'immutable_datetime', 'held_until' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime'];
    }

    /**
     * The category comes straight from the form, so it can be anything. The rule itself refuses what is not on our list.
     *
     * @return array<string, list<mixed>> what every advert must have, whoever adds it
     */
    public static function rules(mixed $category): array
    {
        return [
            'spot' => ['required', Rule::enum(Spot::class)], 'postcode' => ['required', 'digits:4'], 'category' => ['required', Rule::in(self::CATEGORIES)], 'business' => ['required', 'string', 'max:80'], 'title' => ['required', 'string', 'max:80'], 'words' => ['nullable', 'string', 'max:160'],
            'website' => ['nullable', 'url:https', 'max:300', 'required_without:phone', new PublicWebsite], 'phone' => ['nullable', 'string', 'max:20', new PhoneNumber], 'licence' => ['nullable', 'string', 'max:40', Rule::requiredIf(in_array($category, self::LICENSED, true))], 'offer' => ['nullable', 'string', 'max:80'], 'offer_until' => ['nullable', 'required_with:offer', 'date_format:Y-m-d', 'after:today', 'before:'.today()->addYear()->toDateString()], 'picture' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    public const SAY = ['website.required_without' => 'Give a website or a phone number.', 'website.url' => 'The website must start with https://', 'offer_until.required_with' => 'Say until which day the offer is good.', 'licence.required' => 'This trade must show its licence number.'];

    /** An offer that is over never shows. */
    public function offer(): ?string
    {
        return $this->offer !== null && $this->offer_until?->gte(today()) === true ? $this->offer : null;
    }

    public function state(): string
    {
        return match (true) {
            $this->status !== 'live' => $this->status, $this->ends_on->lt(today()) => 'ended', $this->paused_at !== null => 'paused', $this->is_resting => 'resting', $this->starts_on->gt(today()) => 'planned', default => 'live',
        };
    }
}
