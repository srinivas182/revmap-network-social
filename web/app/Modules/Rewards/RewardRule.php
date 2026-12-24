<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $series the first version of this rule
 * @property int $version
 * @property string $name
 * @property string $kind
 * @property string $part
 * @property array<string, mixed> $terms
 * @property string $status
 * @property string|null $note
 * @property CarbonImmutable|null $tried_at
 * @property CarbonImmutable|null $live_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $made_by
 * @property int|null $approved_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class RewardRule extends Model
{
    protected $guarded = [];

    protected $attributes = ['series' => null, 'version' => 1, 'status' => 'draft', 'note' => null, 'tried_at' => null, 'live_at' => null, 'ended_at' => null, 'approved_by' => null];

    protected function casts(): array
    {
        return ['terms' => 'array', ...array_fill_keys(['tried_at', 'live_at', 'ended_at', 'created_at', 'updated_at'], 'immutable_datetime')];
    }

    public function read(): Terms
    {
        return Terms::from($this->terms);
    }

    /** Two rules may not both divide the same money. */
    public function meets(self $other): bool
    {
        return $this->kind === $other->kind && ($this->part === $other->part || $this->part === 'whole' || $other->part === 'whole');
    }
}
