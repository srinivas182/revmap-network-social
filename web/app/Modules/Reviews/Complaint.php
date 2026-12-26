<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $review_id
 * @property int|null $user_id
 * @property bool $by_agent
 * @property string $reason
 * @property string|null $words
 * @property string $status
 * @property string|null $answer
 * @property CarbonImmutable $created_at
 * @property-read Review $review
 */
final class Complaint extends Model
{
    public const REASONS = ['stranger' => 'This person never dealt with the agent', 'private' => 'It shows private details', 'rude' => 'Insults or threats', 'untrue' => 'Something in it is not true', 'rival' => 'It is from a rival or a friend of the agent'];

    protected $table = 'review_complaints';

    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'words' => null, 'answer' => null, 'by_agent' => false];

    protected function casts(): array
    {
        return ['by_agent' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Review, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }
}
