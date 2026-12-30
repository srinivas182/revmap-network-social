<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $listing_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $agents_until the end of step 1; null for a home from before there were steps
 * @property CarbonImmutable $early_until the end of step 2
 * @property CarbonImmutable $soon_until
 * @property CarbonImmutable|null $told_at
 * @property bool $is_teased people outside may read the suburb, the bedrooms and the opening day
 */
final class Phase extends Model
{
    public $incrementing = false;

    protected $table = 'home_phases';

    protected $primaryKey = 'listing_id';

    protected $guarded = [];

    protected $attributes = ['agents_until' => null, 'is_teased' => false];

    /** Who may open the home now. Step 1: agents and buyers agents. Step 2: paid members too. */
    public function step(): string
    {
        return $this->agents_until?->isFuture() === true ? 'agents' : 'members';
    }

    /** When the step that runs now is over. */
    public function next(): CarbonImmutable
    {
        return $this->step() === 'agents' && $this->agents_until !== null ? $this->agents_until : $this->early_until;
    }

    protected function casts(): array
    {
        return array_fill_keys(['started_at', 'agents_until', 'early_until', 'soon_until', 'told_at'], 'immutable_datetime') + ['is_teased' => 'boolean'];
    }
}
