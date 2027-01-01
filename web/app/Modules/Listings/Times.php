<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Roles\RoleContext;
use App\Platform\Support\HomeTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Times implements OpenTimes
{
    public function __construct(private readonly PublicPeople $people, private readonly Listings $listings) {}

    public function home(int $homeId): ?VisitHome
    {
        $home = Listing::query()->find($homeId);

        return $home === null ? null : $this->describe($home);
    }

    public function find(int $id): ?OpenTime
    {
        $visit = Visit::query()->whereKey($id)->first();
        $home = $visit === null ? null : $this->home($visit->listing_id);

        return $visit === null || $home === null ? null : new OpenTime($visit->id, $home->id, $visit->starts_at, $visit->ends_at, $home);
    }

    public function next(int $homeId): array
    {
        $home = $this->home($homeId);

        return $home === null ? [] : array_values(Visit::query()->where('listing_id', $homeId)->where('ends_at', '>', now())->orderBy('starts_at')->get()->map(fn (Visit $one): OpenTime => new OpenTime($one->id, $homeId, $one->starts_at, $one->ends_at, $home))->all());
    }

    public function of(User $user, ?RoleContext $role, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $visits = Visit::query()->whereIn('listing_id', Listing::query()->ownedBy($user, $role)->select('id'))->where('ends_at', '>=', $from)->where('starts_at', '<', $to)->orderBy('starts_at')->limit(500)->get();
        $homes = Listing::query()->whereKey($visits->pluck('listing_id')->unique())->get()->mapWithKeys(fn (Listing $one): array => [$one->id => $this->describe($one)]);

        return array_values($visits->map(fn (Visit $one): OpenTime => new OpenTime($one->id, $one->listing_id, $one->starts_at, $one->ends_at, $homes[$one->listing_id]))->all());
    }

    public function busy(int $agentId): array
    {
        return array_values(Visit::query()->where('ends_at', '>', now())->whereIn('listing_id', Listing::query()->where('agent_id', $agentId)->whereIn('status', Status::live())->select('id'))->get()->map(fn (Visit $one): array => [$one->starts_at, $one->ends_at])->all());
    }

    public function sales(User $user, ?RoleContext $role, bool $isRental = false): array
    {
        return Listing::query()->ownedBy($user, $role)->where('is_rental', $isRental)->whereIn('status', Status::live())->orderByDesc('published_at')->limit(1000)->get()->filter(fn (Listing $one): bool => $one->isShown() || $one->isEarly())->mapWithKeys(fn (Listing $one): array => [$one->id => $one->address()])->all();
    }

    public function mayRun(User $user, ?RoleContext $role, int $homeId): bool
    {
        return Listing::query()->ownedBy($user, $role)->whereKey($homeId)->exists();
    }

    public function homes(User $user, ?RoleContext $role): array
    {
        return Listing::query()->ownedBy($user, $role)->whereNull('external_id')->whereIn('status', [Status::ComingSoon->value, Status::Active->value, Status::UnderOffer->value])->latest('id')->limit(300)->get()->mapWithKeys(fn (Listing $one): array => [$one->id => $one->address() ?: 'No address yet'])->all();
    }

    public function put(int $homeId, ?int $id, CarbonImmutable $start, CarbonImmutable $end): int
    {
        return DB::transaction(function () use ($homeId, $id, $start, $end): int {
            $home = $this->mine($homeId);

            if (Visit::query()->where('listing_id', $homeId)->when($id !== null, fn ($query) => $query->whereKeyNot($id))->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw ValidationException::withMessages(['start' => 'This home is already open then.']);
            }

            $visit = $id === null ? new Visit(['listing_id' => $homeId]) : Visit::query()->where('listing_id', $homeId)->findOrFail($id);
            $visit->fill(['starts_at' => $start, 'ends_at' => $end])->save();
            $this->listings->touched($home, ['visits']);

            return $visit->id;
        });
    }

    public function drop(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $visit = Visit::query()->findOrFail($id);
            $home = $this->mine($visit->listing_id);
            $visit->delete();
            $this->listings->touched($home, ['visits']);
        });
    }

    private function mine(int $homeId): Listing
    {
        $home = Listing::query()->lockForUpdate()->findOrFail($homeId);

        return $home->fromCrm() ? throw ValidationException::withMessages(['start' => 'The times of this home come from your CRM. Change them there.']) : $home;
    }

    private function describe(Listing $home): VisitHome
    {
        $agent = $home->agent_id === null || $home->by_owner ? null : ($this->people->agents([$home->agent_id])[$home->agent_id] ?? null);
        $agency = $home->agency_id === null ? null : ($this->people->agencies([$home->agency_id])[$home->agency_id] ?? null);
        $suburb = trim("{$home->suburb} {$home->state} {$home->postcode}");

        return new VisitHome(
            $home->id, $home->show_address ? $home->address() : $suburb, $home->address() ?: $suburb, HomeTime::zone($home->state), $home->by_owner ? 'the owner' : (implode(' at ', array_filter([$agent['name'] ?? $home->crm_agent['name'] ?? null, $agency['name'] ?? null])) ?: 'the agent'), $home->agent_id, $home->agency_id,
            $agent['phone'] ?? $home->crm_agent['phone'] ?? $agency['phone'] ?? null, $home->priceLabel(), $home->is_rental, ($home->isShown() || $home->isEarly()) && ! in_array($home->status, [Status::Sold, Status::Let], true), $home->fromCrm(), "/property/{$home->id}", $home->isEarly(), $home->by_owner ? [] : $home->with_agents, $home->status === Status::ComingSoon, $home->kind === Kind::Commercial,
        );
    }
}
