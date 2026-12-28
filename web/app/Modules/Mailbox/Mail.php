<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $thread_id
 * @property int|null $from_id
 * @property string $subject
 * @property string $body
 * @property array{to: list<int>, cc: list<int>, bcc: list<int>}|null $drafted
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $from
 */
final class Mail extends Model
{
    protected $guarded = [];

    protected $attributes = ['thread_id' => null, 'drafted' => null, 'sent_at' => null, 'body' => ''];

    protected function casts(): array
    {
        return ['drafted' => 'array', 'sent_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_id');
    }

    /** @return HasMany<MailFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(MailFile::class);
    }

    public function root(): int
    {
        return $this->thread_id ?? $this->id;
    }
}
