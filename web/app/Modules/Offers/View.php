<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Roles\RoleContext;
use Illuminate\Support\Collection;

/** What each side may see of one round. What a buyer sees of the others is decided here, and nowhere else. */
final readonly class View
{
    public function __construct(private OpenTimes $homes, private HomeOwners $owners, private PublicHomes $public, private Deal $deal, private AgencyDirectory $directory) {}

    public function isHost(User $user, ?RoleContext $role, int $listingId): bool
    {
        return $this->owners->sells($user->id, $listingId) || $this->homes->mayRun($user, $role, $listingId) || $this->helps($user, $listingId);
    }

    /** A colleague who was chosen for the offers of this one home. Whoever left the agency is out at once. */
    private function helps(User $user, int $listingId): bool
    {
        return Round::query()->where('listing_id', $listingId)->whereJsonContains('helpers', $user->id)->exists() && in_array($this->homes->home($listingId)?->agencyId, $this->directory->of($user->id), true);
    }

    /** @return array<string, mixed> */
    public function common(Round $round, VisitHome $home): array
    {
        return [
            'round' => ['id' => $round->id, 'stage' => $round->stage(), 'startsAt' => $round->starts_at?->toIso8601String(), 'endsAt' => $round->ends_at->toIso8601String(), 'method' => $round->method, 'methodLabel' => Round::METHODS[$round->method] ?? '', 'type' => $round->type, 'typeLabel' => Round::TYPES[$round->type] ?? '', 'clock' => $round->has_clock, 'late' => $round->late_minutes, 'early' => $round->may_end_early, 'mayLower' => $round->may_lower, 'mayReturn' => $round->may_return, 'shows' => $round->shows, 'needsId' => $round->needs_id, 'terms' => $round->terms],
            'home' => ['id' => $home->id, 'address' => $home->address, 'price' => $home->price, 'link' => $home->link, 'zone' => $home->zone, 'host' => $home->host, 'phone' => $home->phone, 'photo' => $this->public->find($home->id)->card['photos'][0] ?? null],
            'now' => now()->toIso8601String(), 'rules' => Rules::of($round, $home->zone), 'conditions' => Round::CONDITIONS, 'others' => $this->others($round),
        ];
    }

    /**
     * The same numbers for every buyer.
     *
     * @return array{count: int|null, best: int|null}
     */
    public function others(Round $round): array
    {
        $seen = $round->shows === 'none' ? collect() : $round->offers()->with('versions')->get()->filter(fn (Offer $one): bool => $one->isSeen());
        $best = $round->shows === 'best' ? $seen->max(fn (Offer $one): int => $one->now()->price) : null;

        return ['count' => $round->shows === 'none' ? null : $seen->count(), 'best' => $best === null ? null : (int) $best];
    }

    /** @return array<string, mixed> */
    public function buyer(Round $round, VisitHome $home, User $user): array
    {
        $mine = $round->offers()->with('versions')->where('user_id', $user->id)->first();

        return [...$this->common($round, $home), 'agreement' => Rules::agreement($home->host), 'me' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
            'mine' => $mine === null ? null : ['id' => $mine->id, 'number' => $mine->number, 'status' => $mine->status, 'hasId' => $mine->id_files !== null, 'legal' => $mine->legal, 'theirs' => $mine->status === 'chosen' ? $round->legal : null, 'versions' => $mine->versions->map(fn (Version $one): array => $one->toView())->reverse()->values(), 'isBest' => $round->shows === 'best' && $mine->isSeen() && $this->others($round)['best'] === $mine->now()->price]];
    }

    /** @return array<string, mixed> */
    public function host(Round $round, VisitHome $home, User $user): array
    {
        $offers = $round->offers()->with('versions')->get();
        $standing = $offers->filter(fn (Offer $one): bool => $one->isSeen());
        $sellers = $this->deal->sellers($home->id);
        $isSeller = $this->owners->sells($user->id, $home->id);
        $marks = $this->marks($standing);

        return [...$this->common($round, $home), 'fullAddress' => $home->fullAddress, 'legal' => $round->legal, 'helpers' => User::query()->whereKey($round->helpers)->orderBy('name')->pluck('name')->all(), 'isSeller' => $isSeller, 'sellers' => array_map(fn (User $one): string => $one->name, $sellers), 'proposed' => $round->proposed_id, 'chosen' => $round->chosen_id, 'how' => $round->how,
            'offers' => $offers->sortByDesc(fn (Offer $one): array => [$one->stands() ? 1 : 0, $one->now()->price, -$one->id])->map(fn (Offer $one): array => ['id' => $one->id, 'number' => $one->number, 'name' => $one->name(), 'email' => $one->person['email'] ?? null, 'phone' => $one->person['phone'] ?? null, 'status' => $one->status, 'flag' => $one->flag !== null && $one->cleared_at === null ? $one->flag : null, 'papers' => array_column($one->id_files ?? [], 'name'), 'legal' => $one->legal, 'lead' => $isSeller ? null : $one->lead_id, 'marks' => $marks[$one->id] ?? [], 'versions' => $one->versions->map(fn (Version $version): array => $version->toView())->reverse()->values()])->values(),
            'steps' => $round->steps()->latest('id')->limit(200)->reorder('id', 'desc')->get()->map(fn (Step $one): array => ['id' => $one->id, 'who' => Step::WHO[$one->who] ?? $one->who, 'kind' => $one->kind, 'words' => $one->words, 'at' => $one->at->toIso8601String()]),
        ];
    }

    /**
     * Plain facts that help to compare. No score, and no advice whom to choose.
     *
     * @param  Collection<int, Offer>  $offers
     * @return array<int, list<string>>
     */
    private function marks(Collection $offers): array
    {
        if ($offers->count() < 2) {
            return [];
        }

        $best = $offers->max(fn (Offer $one): int => $one->now()->price);
        $fast = $offers->min(fn (Offer $one): int => $one->now()->settle_days);

        return $offers->mapWithKeys(fn (Offer $one): array => [$one->id => array_keys(array_filter(['Highest' => $one->now()->price === $best, 'No conditions' => $one->now()->conditions === [], 'Settles first' => $one->now()->settle_days === $fast]))])->all();
    }
}
