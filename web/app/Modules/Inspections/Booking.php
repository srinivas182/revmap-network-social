<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Meet\Contracts\VideoRooms;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One person, or a couple, at one visit.
 *
 * @property int $id
 * @property string $token opens the page of this visit, without an account
 * @property string|null $key
 * @property int $listing_id
 * @property int|null $visit_id
 * @property bool $is_private
 * @property bool $by_video
 * @property int|null $agency_id
 * @property int|null $agent_id
 * @property int|null $person_id
 * @property int|null $lead_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property int $people
 * @property string|null $agreed null when the person did not say yes to contact
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $status asked, booked or cancelled
 * @property int $sequence
 * @property string|null $reason
 * @property CarbonImmutable|null $came_at
 * @property string|null $came_by
 * @property array{like: string, price: string|null, next: list<string>, words: string|null, at: string}|null $feedback
 * @property CarbonImmutable|null $thanked_at
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $texted_at
 * @property CarbonImmutable|null $agent_told_at
 * @property CarbonImmutable|null $noted_at the last weekly news about the home
 * @property CarbonImmutable|null $quiet_at the visitor wants no more of it
 * @property CarbonImmutable|null $cleared_at
 * @property CarbonImmutable $created_at
 */
final class Booking extends Model
{
    protected $guarded = [];

    protected $hidden = ['token'];

    protected $attributes = ['key' => null, 'visit_id' => null, 'is_private' => false, 'by_video' => false, 'agency_id' => null, 'agent_id' => null, 'person_id' => null, 'lead_id' => null, 'email' => null, 'phone' => null, 'people' => 1, 'agreed' => null, 'status' => 'booked', 'sequence' => 0, 'reason' => null, 'came_at' => null, 'came_by' => null, 'feedback' => null, 'thanked_at' => null, 'reminded_at' => null, 'texted_at' => null, 'agent_told_at' => null, 'noted_at' => null, 'quiet_at' => null, 'cleared_at' => null];

    /** One person in the trail of a shared link. */
    public function mark(): string
    {
        return $this->lead_id === null ? "visit:{$this->id}" : "lead:{$this->lead_id}";
    }

    protected function casts(): array
    {
        return ['is_private' => 'boolean', 'by_video' => 'boolean', 'feedback' => 'array', 'people' => 'integer', 'sequence' => 'integer', ...array_fill_keys(['starts_at', 'ends_at', 'came_at', 'thanked_at', 'reminded_at', 'texted_at', 'agent_told_at', 'noted_at', 'quiet_at', 'cleared_at', 'created_at'], 'immutable_datetime')];
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function coming(Builder $query): void
    {
        $query->whereIn('status', ['asked', 'booked'])->where('ends_at', '>', now());
    }

    /**
     * An agent sees the visits of their own homes, the agency all of them.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ranBy(Builder $query, User $user, ?RoleContext $role): void
    {
        match (true) {
            in_array($role?->role, [Role::Agent, Role::PropertyManager], true) => $query->where('agent_id', $user->id)->where('agency_id', $role->agencyId),
            $role?->role === Role::Seller => $query->where('agent_id', $user->id)->whereNull('agency_id'),
            in_array($role?->role, [Role::Agency, Role::Staff], true) && $role->agencyId !== null => $query->where('agency_id', $role->agencyId),
            default => $query->whereRaw('false'),
        };
    }

    /** @return array{name: string, email: string|null, phone: string|null} */
    public function person(): array
    {
        return ['name' => $this->name, 'email' => $this->email, 'phone' => $this->phone];
    }

    /** Our link to the video room, once the agent said yes. */
    public function room(): ?string
    {
        return $this->by_video && $this->status === 'booked' ? app(VideoRooms::class)->link("visit.{$this->id}") : null;
    }

    public function link(): string
    {
        return url("/visit/{$this->token}");
    }

    /** Such as "Saturday 6 February, 10:00 am to 10:30 am", by the clock of the home. */
    public static function when(CarbonImmutable $start, CarbonImmutable $end, string $zone): string
    {
        $start = $start->setTimezone($zone);

        return "{$start->format('l j F, g:i a')} to {$end->setTimezone($zone)->format('g:i a')}";
    }
}
