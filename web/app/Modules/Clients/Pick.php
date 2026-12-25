<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A home that the agent chose for one client.
 *
 * @property int $id
 * @property int $brief_id
 * @property int|null $listing_id
 * @property array{address: string, price: string|null, link: string|null, facts: string|null}|null $other
 * @property string|null $note
 * @property string|null $answer yes, maybe or no
 * @property string|null $reply
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable|null $seen_at
 * @property CarbonImmutable $created_at
 * @property-read Brief $brief
 */
final class Pick extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'client_homes';

    protected $guarded = [];

    protected $attributes = ['listing_id' => null, 'other' => null, 'note' => null, 'answer' => null, 'reply' => null, 'answered_at' => null, 'seen_at' => null];

    protected function casts(): array
    {
        return ['other' => 'array', 'answered_at' => 'immutable_datetime', 'seen_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Brief, $this> */
    public function brief(): BelongsTo
    {
        return $this->belongsTo(Brief::class, 'brief_id');
    }
}
