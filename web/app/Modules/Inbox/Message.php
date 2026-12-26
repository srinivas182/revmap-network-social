<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $thread_id
 * @property int|null $user_id
 * @property Side $side
 * @property string|null $words
 * @property int|null $home_id
 * @property string $key
 * @property bool $by_email
 * @property bool $is_auto a workflow sent it
 * @property CarbonImmutable|null $removed_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, MessageFile> $files
 * @property-read Thread $thread
 * @property-read User|null $user
 */
final class Message extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'thread_messages';

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'words' => null, 'home_id' => null, 'by_email' => false, 'is_auto' => false, 'removed_at' => null];

    protected function casts(): array
    {
        return ['side' => Side::class, 'by_email' => 'boolean', 'is_auto' => 'boolean', 'removed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return HasMany<MessageFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(MessageFile::class);
    }

    /** @return BelongsTo<Thread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Bank details, gift cards and crypto are how people lose a deposit. The reader gets a warning, the message still comes. */
    public function asksForMoney(): bool
    {
        return $this->words !== null && preg_match('/\bbsb\b|\b\d{3}[- ]\d{3}\b.{0,40}\b\d{6,10}\b|\baccount (number|no)\b|\bbank (details|account)\b|gift ?cards?|\b(bitcoin|crypto|usdt)\b|western union|moneygram/i', $this->words) === 1;
    }
}
