<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Papers that show who owns a home. Private, encrypted, and gone 30 days after the decision.
 *
 * @property int $id
 * @property int $card_id
 * @property int $user_id
 * @property string $relation
 * @property list<array{path: string, name: string, mime: string, size: int}> $files
 * @property string $signed_words
 * @property string $signed_by
 * @property string $status
 * @property string|null $reason
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $files_gone_at
 * @property CarbonImmutable $created_at
 * @property-read Card $card
 */
final class Proof extends Model
{
    public const UPDATED_AT = null;

    public const RELATIONS = ['owner' => 'I am the owner', 'together' => 'I own it with others, and they agree', 'company' => 'My company owns it', 'attorney' => 'I act for the owner, with papers'];

    protected $table = 'card_proofs';

    protected $guarded = [];

    protected $attributes = ['status' => 'waiting', 'reason' => null, 'decided_by' => null, 'decided_at' => null, 'files_gone_at' => null];

    protected function casts(): array
    {
        return ['files' => 'array', 'decided_at' => 'immutable_datetime', 'files_gone_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Card, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }
}
