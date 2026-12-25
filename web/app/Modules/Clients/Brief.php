<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What one client of a buyers agent looks for.
 *
 * @property int $id
 * @property int $agent_id
 * @property int|null $user_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $status new: not joined, open, bought or ended
 * @property array<string, mixed> $wish
 * @property string|null $words
 * @property string $token
 * @property CarbonImmutable|null $joined_at
 * @property array{path: string, name: string, mime: string, size: int}|null $paper
 * @property string|null $paper_mark
 * @property CarbonImmutable|null $paper_until
 * @property array{name: string, at: string, mark: string}|null $agreed
 * @property CarbonImmutable $looked_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable $created_at
 * @property-read User $agent
 * @property-read Collection<int, Pick> $picks
 */
final class Brief extends Model
{
    protected $table = 'client_briefs';

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'phone' => null, 'status' => 'new', 'words' => null, 'joined_at' => null, 'paper' => null, 'paper_mark' => null, 'paper_until' => null, 'agreed' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['wish' => 'array', 'paper' => 'encrypted:array', 'agreed' => 'array', 'paper_until' => 'immutable_date', 'joined_at' => 'immutable_datetime', 'looked_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return HasMany<Pick, $this> */
    public function picks(): HasMany
    {
        return $this->hasMany(Pick::class, 'brief_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['new', 'open'], true);
    }

    /** The client said yes to the paper that is here now, and it has not run out. */
    public function hasAuthority(): bool
    {
        return $this->agreed !== null && $this->agreed['mark'] === $this->paper_mark && ($this->paper_until === null || $this->paper_until->gte(today()));
    }

    /** @return 'none'|'waits'|'agreed'|'over' */
    public function paperState(): string
    {
        return match (true) {
            $this->paper === null => 'none', $this->agreed === null || $this->agreed['mark'] !== $this->paper_mark => 'waits', $this->hasAuthority() => 'agreed', default => 'over'
        };
    }
}
