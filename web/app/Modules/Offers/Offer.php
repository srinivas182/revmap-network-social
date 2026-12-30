<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

/**
 * @property int $id
 * @property int $round_id
 * @property int|null $user_id
 * @property int $number
 * @property string $status
 * @property array{name: string, email: string, phone: string|null}|null $person
 * @property string $agreed
 * @property list<array{path: string, name: string, mime: string, size: int}>|null $id_files
 * @property CarbonImmutable|null $id_at
 * @property CarbonImmutable|null $id_gone_at
 * @property string|null $flag
 * @property int|null $cleared_by
 * @property CarbonImmutable|null $cleared_at
 * @property int|null $lead_id
 * @property array<string, mixed>|null $details who buys, the loan and special wishes
 * @property string $progress
 * @property string|null $progress_words
 * @property array<string, string|null>|null $legal
 * @property CarbonImmutable $created_at
 * @property-read Round $round
 * @property-read Collection<int, Version> $versions oldest first
 * @property-read User|null $user
 */
final class Offer extends Model
{
    /** Where the agent is with an offer. The buyer reads it too. */
    public const PROGRESS = ['received' => 'Received', 'progressed' => 'Progressed', 'incomplete' => 'Incomplete', 'declined' => 'Declined'];

    protected $guarded = [];

    protected $attributes = ['status' => 'in', 'person' => null, 'id_files' => null, 'id_at' => null, 'id_gone_at' => null, 'flag' => null, 'cleared_by' => null, 'cleared_at' => null, 'lead_id' => null, 'legal' => null, 'details' => null, 'progress' => 'received', 'progress_words' => null];

    protected function casts(): array
    {
        return ['person' => 'array', 'legal' => 'encrypted:array', 'details' => 'encrypted:array', 'id_files' => 'array', ...array_fill_keys(['id_at', 'id_gone_at', 'cleared_at', 'created_at'], 'immutable_datetime')];
    }

    /** @return BelongsTo<Round, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Version, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(Version::class)->orderBy('id');
    }

    public function now(): Version
    {
        return $this->versions->last() ?? throw new LogicException('An offer has at least one version.');
    }

    /** The seller can say yes to it. */
    public function stands(): bool
    {
        return in_array($this->status, ['in', 'chosen'], true);
    }

    /** Counts in the numbers that other buyers see. */
    public function isSeen(): bool
    {
        return $this->stands() && ($this->flag === null || $this->cleared_at !== null || app(Settings::class)->get('offers.hold-doubts') !== true);
    }

    /** What others see in place of a name. It says nothing about the person, and is another one for each home. */
    public function code(): string
    {
        return Str::upper(substr(hash_hmac('sha256', "offer.{$this->id}", (string) config('app.key')), 0, 4));
    }

    public function name(): string
    {
        return $this->person['name'] ?? "Buyer {$this->number}";
    }
}
