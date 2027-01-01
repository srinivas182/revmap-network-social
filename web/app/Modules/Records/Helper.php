<?php

declare(strict_types=1);

namespace App\Modules\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Someone who may add to a few rooms for some days, without an account.
 *
 * @property int $id
 * @property int $record_id
 * @property string $name
 * @property string $kind
 * @property string $token_hash
 * @property string $token
 * @property list<int> $rooms
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable|null $seen_at
 * @property-read Record $record
 */
final class Helper extends Model
{
    public const KINDS = ['Photographer', 'Trade', 'Family', 'Agent', 'Other'];

    public const DAYS = [1, 7, 30];

    public const UPDATED_AT = null;

    protected $table = 'record_helpers';

    protected $guarded = [];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'rooms' => 'array', 'ends_at' => 'immutable_datetime', 'seen_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Record, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class);
    }

    /** @param list<int> $rooms */
    public static function invite(Record $record, string $name, string $kind, array $rooms, int $days): self
    {
        $token = Str::random(40);

        return self::query()->create(['record_id' => $record->id, 'name' => $name, 'kind' => $kind, 'rooms' => $rooms, 'token' => $token, 'token_hash' => hash('sha256', $token), 'ends_at' => now()->addDays($days)]);
    }

    public static function by(string $token): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->where('ends_at', '>', now())->first();
    }
}
