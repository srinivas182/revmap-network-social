<?php

declare(strict_types=1);

namespace App\Modules\Social;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $account_id
 * @property string $place
 * @property string $name
 * @property string $title
 * @property string $words
 * @property string $link
 * @property string $picture
 * @property string $key
 * @property string $state
 * @property string|null $why
 * @property string|null $address
 * @property CarbonImmutable|null $posted_at
 * @property CarbonImmutable $created_at
 * @property-read Account|null $account
 */
final class SocialPost extends Model
{
    protected $guarded = [];

    protected $attributes = ['state' => 'waiting', 'why' => null, 'address' => null, 'posted_at' => null];

    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
