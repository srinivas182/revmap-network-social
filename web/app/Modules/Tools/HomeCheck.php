<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property int $listing_id
 * @property array<string, array{mark?: string|null, note?: string|null}> $items
 * @property int|null $stars
 * @property string|null $verdict
 * @property string|null $price
 * @property string|null $words
 * @property bool $is_shown people in the same folder may read it
 * @property int $version
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 */
final class HomeCheck extends Model
{
    protected $guarded = [];

    protected $attributes = ['items' => '{}', 'stars' => null, 'verdict' => null, 'price' => null, 'words' => null, 'is_shown' => true, 'version' => 0, 'sent_at' => null];

    protected function casts(): array
    {
        return ['items' => 'array', 'stars' => 'integer', 'is_shown' => 'boolean', 'version' => 'integer', 'sent_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CheckPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(CheckPhoto::class, 'check_id')->orderBy('id');
    }

    /** @return list<string> */
    public function bad(): array
    {
        return array_keys(array_filter($this->items, fn (array $one): bool => ($one['mark'] ?? null) === 'bad'));
    }

    /** @return array<string, int|null> title of a part => score */
    public function parts(): array
    {
        return array_map(fn (array $part): ?int => Items::score(array_intersect_key($this->items, $part['items'])), Items::PARTS);
    }
}
