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
 * @property int|null $listing_id
 * @property int|null $seen_id a home that is not on SRE
 * @property array<string, array{mark?: int|string|null, note?: string|null, name?: string|null}> $items
 * @property int|null $stars
 * @property string|null $verdict
 * @property string|null $price
 * @property string|null $words
 * @property bool $is_shown people in the same folder may read it
 * @property bool $counts the agent and the seller may see these marks in a total, without a name
 * @property int $version
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 */
final class HomeCheck extends Model
{
    protected $guarded = [];

    protected $attributes = ['items' => '{}', 'stars' => null, 'verdict' => null, 'price' => null, 'words' => null, 'is_shown' => true, 'counts' => false, 'version' => 0, 'listing_id' => null, 'seen_id' => null, 'sent_at' => null];

    protected function casts(): array
    {
        return ['items' => 'array', 'stars' => 'integer', 'is_shown' => 'boolean', 'counts' => 'boolean', 'version' => 'integer', 'sent_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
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

    public function at(): string
    {
        return $this->seen_id === null ? (string) $this->listing_id : "s{$this->seen_id}";
    }

    public function score(): ?float
    {
        return Items::score($this->items);
    }

    /** @return array<string, float|null> key of a part => score */
    public function parts(): array
    {
        $parts = [];

        foreach (array_keys(Items::PARTS) as $part) {
            $parts[$part] = Items::score(Items::inPart($part, $this->items));
        }

        return $parts;
    }

    public function done(): int
    {
        return count(array_filter($this->items, fn (array $one): bool => ($one['mark'] ?? null) !== null));
    }

    public function remove(): void
    {
        $this->photos->each(fn (CheckPhoto $photo) => $photo->delete());
        $this->delete();
    }
}
