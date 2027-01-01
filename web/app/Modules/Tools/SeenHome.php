<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A home that somebody looks at and that is not on SRE. They typed the address; we keep their link, and copy nothing behind it.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $folder_id
 * @property int|null $listing_id
 * @property int|null $card_id the home that they live in now
 * @property string $address
 * @property string $plain
 * @property string $suburb
 * @property string $state
 * @property string $postcode
 * @property string|null $link
 * @property string|null $price
 * @property int|null $beds
 * @property int|null $baths
 * @property int|null $cars
 * @property int|null $land
 * @property CarbonImmutable $created_at
 * @property-read User $user
 */
final class SeenHome extends Model
{
    protected $guarded = [];

    protected $attributes = ['folder_id' => null, 'listing_id' => null, 'card_id' => null, 'link' => null, 'price' => null, 'beds' => null, 'baths' => null, 'cars' => null, 'land' => null];

    protected function casts(): array
    {
        return ['beds' => 'integer', 'baths' => 'integer', 'cars' => 'integer', 'land' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<HomeCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(HomeCheck::class, 'seen_id');
    }

    /** The photos go too, of everyone who looked at it. */
    public function remove(): void
    {
        $this->checks()->with('photos')->get()->each(fn (HomeCheck $one) => $one->remove());
        $this->delete();
    }
}
