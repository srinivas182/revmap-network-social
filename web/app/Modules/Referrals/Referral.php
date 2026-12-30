<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
 * @property int|null $fee dollars with GST that the agent pays when this tenant moves in
 * @property array<string, mixed>|null $details
 * @property array{name: string, email: string, phone: string|null}|null $invited an agent who is not on SRE yet
 * @property int|null $home_id the home that a buyer or a tenant wants
 * @property string|null $home_words
 * @property int|null $wish_id the agent that the sender would like
 * @property CarbonImmutable|null $proved_at
 * @property string|null $ended_why
 * @property CarbonImmutable|null $offered_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable|null $cleared_at
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 * @property-read User|null $agent
 * @property-read User|null $wish
 */
final class Referral extends Model
{
    /** The steps, in order, and what people read. */
    public const STEPS = ['new' => 'With SRE', 'offered' => 'Offered to an agent', 'working' => 'An agent looks after it', 'listed' => 'The home is listed', 'won' => 'Done', 'lost' => 'Not going ahead'];

    /** Only the sender sees these. Nobody was told yet. */
    public const UNSENT = ['draft' => 'Not sent yet', 'code' => 'Waits for the code'];

    protected $guarded = [];

    protected $attributes = ['step' => 'new', 'email' => null, 'phone' => null, 'street' => null, 'suburb' => null, 'state' => null, 'postcode' => null, 'words' => null, 'details' => null, 'invited' => null, 'home_id' => null, 'home_words' => null, 'wish_id' => null, 'proved_at' => null, 'agent_id' => null, 'agency_id' => null, 'lead_id' => null, 'listing_id' => null, 'rate' => null, 'ended_why' => null, 'offered_at' => null, 'ended_at' => null, 'cleared_at' => null];

    protected function casts(): array
    {
        return ['kind' => Kind::class, 'details' => 'array', 'invited' => 'array', ...array_fill_keys(['proved_at', 'offered_at', 'ended_at', 'cleared_at', 'created_at'], 'immutable_datetime')];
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

    /** @return BelongsTo<User, $this> */
    public function wish(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wish_id');
    }

    /**
     * Everything that was sent. A draft belongs to its writer alone.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function sent(Builder $query): void
    {
        $query->whereNotIn('step', array_keys(self::UNSENT));
    }

    /** Such as BUY202600006. People read it out on the phone, so it never changes. */
    public function code(): string
    {
        return ['buyer' => 'BUY', 'tenant' => 'TEN', 'seller' => 'SELL', 'investor' => 'INV'][$this->kind->value].$this->created_at->setTimezone('Australia/Melbourne')->format('Y').str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** pending, accepted or closed. A no, and no answer, are kept beside the lead, because it goes on to somebody else. */
    public function state(): string
    {
        return match ($this->step) {
            'working', 'listed', 'won' => 'accepted', 'lost' => 'closed', default => 'pending',
        };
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
