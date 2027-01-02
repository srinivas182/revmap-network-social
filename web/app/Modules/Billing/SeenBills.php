<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\HomeBills;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Which invoices somebody may read. One place, so the page of a home never shows more than the page Invoices. */
final readonly class SeenBills implements HomeBills
{
    /** What is paid for one home: its subject is the home. */
    private const HOMES = [Kind::Listing, Kind::Boost, Kind::Featured, Kind::Offers];

    public function __construct(private CurrentRole $current) {}

    public function of(User $user, int $listingId): array
    {
        return array_values(Bill::query()->with(['lines', 'payer'])->whereNotNull('number')->whereIn('kind', self::HOMES)->where($this->seen($user, Payer::seenBy($user, $this->current->get())))
            ->whereHas('lines', fn (Builder $line) => $line->where('subject_id', $listingId))->latest('id')->limit(20)->get()->map(fn (Bill $one): array => BillingController::card($one))->all());
    }

    /** The agency of an agent, who may read what it pays for their homes. */
    public function agency(): ?int
    {
        $role = $this->current->get();

        return $role?->agencyId !== null && in_array($role->role, [Role::Agent, Role::PropertyManager], true) ? $role->agencyId : null;
    }

    /**
     * An agent also sees what the agency pays for their own homes, and for a seller or owner who was sent to them: to look at and not to pay.
     *
     * @param  list<int>  $mine  payers
     * @return Closure(Builder<Bill>): Builder<Bill>
     */
    public function seen(User $user, array $mine): Closure
    {
        $agency = $this->agency();

        return fn (Builder $any): Builder => $any->whereIn('payer_id', $mine)->when($agency !== null, fn (Builder $query) => $query->orWhere(fn (Builder $own) => $own
            ->whereIn('payer_id', Payer::query()->where('agency_id', $agency)->select('id'))->where(fn (Builder $kind) => $kind
            ->where(fn (Builder $homes) => $homes->whereIn('kind', self::HOMES)->whereHas('lines', fn (Builder $line) => $line->whereIn('subject_id', DB::table('listings')->where('agent_id', $user->id)->select('id'))))
            ->orWhere(fn (Builder $lead) => $lead->where(['kind' => Kind::Referral, 'user_id' => $user->id])))));
    }
}
