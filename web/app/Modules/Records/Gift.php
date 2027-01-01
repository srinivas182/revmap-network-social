<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A card that an agent started for an owner, until the owner says yes or no.
 *
 * @property int $id
 * @property int $record_id
 * @property int $agent_id
 * @property string $name
 * @property string $email
 * @property string|null $token_hash
 * @property CarbonImmutable|null $sent_at
 * @property int $sent
 * @property CarbonImmutable $created_at
 * @property-read Record $record
 * @property-read User $agent
 */
final class Gift extends Model
{
    /** After these days without an answer the card and its photos are deleted. */
    public const DAYS = 60;

    public const MOST_SENT = 4;

    public const UPDATED_AT = null;

    protected $table = 'record_gifts';

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $attributes = ['sent' => 0];

    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime', 'sent' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Record, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
