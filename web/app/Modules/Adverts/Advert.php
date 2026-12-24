<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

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
 */
final class Advert extends Model
{
    /** Real estate is not here on purpose: no agency ever sees a rival's advert on its own listing. */
    public const CATEGORIES = ['Home loans', 'Building inspections', 'Conveyancing', 'Moving', 'Plumbing', 'Electrical', 'Cleaning', 'Painting', 'Gardening', 'Building and renovation', 'Flooring', 'Furniture', 'Solar', 'Security', 'Insurance', 'Pest control', 'Pools', 'Storage', 'Local shop or cafe', 'Health and fitness', 'Childcare', 'Other local service'];

    /** Trades that must show a licence number. */
    public const LICENSED = ['Plumbing', 'Electrical', 'Building and renovation', 'Building inspections', 'Pest control', 'Home loans', 'Security'];

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'words' => null, 'website' => null, 'phone' => null, 'licence' => null, 'picture' => null, 'status' => 'waiting', 'paused_at' => null];

    protected function casts(): array
    {
        return ['spot' => Spot::class, 'picture' => 'array', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'paused_at' => 'immutable_datetime'];
    }

    public function state(): string
    {
        return match (true) {
            $this->status !== 'live' => $this->status, $this->ends_on->lt(today()) => 'ended', $this->paused_at !== null => 'paused', $this->starts_on->gt(today()) => 'planned', default => 'live',
        };
    }
}
