<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Somebody whom a member knows, and who wants to buy, rent, sell or invest.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $role
 * @property Kind $kind
 * @property string $step
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $street
 * @property string|null $suburb
 * @property string|null $state
 * @property string|null $postcode
 * @property string|null $words
 * @property string $agreed
 * @property int|null $agent_id
 * @property int|null $agency_id
 * @property int|null $lead_id
 * @property int|null $listing_id
 * @property int|null $rate hundredths of a percent of the sold price that the agent agreed to pay
 * @property string|null $ended_why
 * @property CarbonImmutable|null $offered_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable|null $cleared_at
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 * @property-read User|null $agent
 */
final class Referral extends Model
{
    /** The steps, in order, and what people read. */
    public const STEPS = ['new' => 'With SRE', 'offered' => 'Offered to an agent', 'working' => 'An agent looks after it', 'listed' => 'The home is listed', 'won' => 'Done', 'lost' => 'Not going ahead'];

    protected $guarded = [];

    protected $attributes = ['step' => 'new', 'email' => null, 'phone' => null, 'street' => null, 'suburb' => null, 'state' => null, 'postcode' => null, 'words' => null, 'agent_id' => null, 'agency_id' => null, 'lead_id' => null, 'listing_id' => null, 'rate' => null, 'ended_why' => null, 'offered_at' => null, 'ended_at' => null, 'cleared_at' => null];

    protected function casts(): array
    {
        return ['kind' => Kind::class, ...array_fill_keys(['offered_at', 'ended_at', 'cleared_at', 'created_at'], 'immutable_datetime')];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function place(): string
    {
        return trim(implode(', ', array_filter([$this->street, trim("{$this->suburb} {$this->state} {$this->postcode}")])));
    }

    /** @param array<string, mixed> $more */
    public function go(string $step, ?int $by, ?string $words = null, array $more = []): void
    {
        $this->update(['step' => $step, 'ended_at' => in_array($step, ['won', 'lost'], true) ? now() : null, ...$more]);
        DB::table('referral_steps')->insert(['referral_id' => $this->id, 'user_id' => $by, 'step' => $step, 'words' => $words, 'created_at' => now()]);
    }
}
