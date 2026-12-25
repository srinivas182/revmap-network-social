<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $ends_at
 * @property array{places: list<string>, most: int|null, beds: int|null} $wants
 * @property array<int, int> $bills the days that each bill gave
 * @property CarbonImmutable|null $told_end_at
 * @property-read User|null $user
 */
final class Pass extends Model
{
    protected $table = 'early_passes';

    protected $guarded = [];

    protected $attributes = ['wants' => '{"places":[],"most":null,"beds":null}', 'bills' => '{}', 'told_end_at' => null];

    protected function casts(): array
    {
        return ['wants' => 'array', 'bills' => 'array', 'ends_at' => 'immutable_datetime', 'told_end_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A home without a price can never prove that it fits, so it counts as a fit and says so on its card. */
    public function wantsHome(PublicHome $home, string $suburb): bool
    {
        return ($this->wants['places'] === [] || in_array($suburb, $this->wants['places'], true)) && ($this->wants['most'] === null || $home->price === null || $home->price <= $this->wants['most']) && ($this->wants['beds'] === null || ($home->beds ?? 0) >= $this->wants['beds']);
    }
}
