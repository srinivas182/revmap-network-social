<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person who wants to rent one home, with a copy of the form as it was that day.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $user_id
 * @property int|null $group_id
 * @property string|null $code
 * @property string $status
 * @property array<string, mixed>|null $form
 * @property list<array{kind: string, label: string, file: array{path: string, name: string, mime: string, size: int}}>|null $papers
 * @property CarbonImmutable $move_on
 * @property int $months
 * @property int $people
 * @property bool $may_keep
 * @property string|null $reason
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $wiped_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, Step> $steps
 * @property-read Collection<int, Reference> $references
 * @property-read User|null $user
 */
final class Application extends Model
{
    public const OPEN = ['sent', 'reading', 'short', 'offered'];

    public const LABELS = ['sent' => 'Sent', 'reading' => 'Being read', 'short' => 'On the short list', 'offered' => 'The home is offered to you', 'accepted' => 'You said yes', 'declined' => 'Not this time', 'withdrawn' => 'Taken back', 'gone' => 'The home was let to someone else'];

    protected $table = 'rental_applications';

    protected $guarded = [];

    protected $attributes = ['group_id' => null, 'code' => null, 'status' => 'sent', 'papers' => null, 'may_keep' => false, 'reason' => null, 'decided_at' => null, 'wiped_at' => null];

    protected function casts(): array
    {
        return ['form' => 'encrypted:array', 'papers' => 'encrypted:array', 'move_on' => 'immutable_date', 'may_keep' => 'boolean', 'decided_at' => 'immutable_datetime', 'wiped_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return HasMany<Step, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(Step::class, 'application_id')->orderBy('id');
    }

    /** @return HasMany<Reference, $this> */
    public function references(): HasMany
    {
        return $this->hasMany(Reference::class, 'application_id')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function name(): string
    {
        return (string) ($this->form['name'] ?? 'Someone');
    }
}
