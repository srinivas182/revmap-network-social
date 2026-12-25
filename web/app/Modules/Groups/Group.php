<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A club, school or charity that raises money. Its account holds the links, rewards and wallet.
 *
 * @property int $id
 * @property int $account_id
 * @property string $legal_name
 * @property string $abn
 * @property string $name
 * @property array{cause: string, aim: string|null, goal: int|null, suburb: string|null, give?: string|null, picture: array{place: string, path: string, width: int, height: int}|null}|null $page
 * @property array{name: string, cause: string, aim: string|null, goal: int|null, suburb: string|null, give?: string|null, picture: array{place: string, path: string, width: int, height: int}|null}|null $draft
 * @property CarbonImmutable|null $sent_at
 * @property int|null $sent_by
 * @property string|null $reason
 * @property bool $by_sre
 * @property string $status
 * @property CarbonImmutable|null $live_at
 * @property CarbonImmutable $created_at
 * @property-read User $account
 * @property-read Collection<int, Person> $people
 */
final class Group extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'page' => null, 'draft' => null, 'sent_at' => null, 'sent_by' => null, 'reason' => null, 'live_at' => null];

    protected function casts(): array
    {
        return ['by_sre' => 'boolean', 'page' => 'array', 'draft' => 'array', 'sent_at' => 'immutable_datetime', 'live_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Person, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
    }

    public function slug(): string
    {
        return Str::slug($this->name)."-{$this->id}";
    }

    public function isLive(): bool
    {
        return $this->status === 'live' && $this->page !== null;
    }
}
