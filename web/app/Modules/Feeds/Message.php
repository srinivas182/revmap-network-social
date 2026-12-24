<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int|null $connection_id
 * @property string $way https, folder, by-hand, collected, ftp, soldly or soldly-all
 * @property string|null $name
 * @property string $path
 * @property int $size
 * @property string $status
 * @property string|null $error
 * @property int $listings
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $read_at
 */
final class Message extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'feed_messages';

    protected $guarded = [];

    protected $attributes = ['status' => 'waiting', 'error' => null, 'listings' => 0, 'read_at' => null];

    /** @return HasMany<Item, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'read_at' => 'immutable_datetime'];
    }
}
