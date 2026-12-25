<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Collection;

final readonly class OffersToday implements ProvidesToday
{
    public function __construct(private OpenTimes $homes, private OnPage $page, private HomeOwners $owners) {}

    public function kpis(User $user, RoleContext $role): array
    {
        $rounds = $this->rounds($user, $role);

        return $rounds->isEmpty() ? [] : [new Kpi('Offers', number_format($rounds->sum(fn (Round $one): int => $one->offers->where('status', 'in')->count())), $rounds->count() === 1 ? 'For 1 home' : "For {$rounds->count()} homes", 'plain', '/offers', order: 2)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        $tasks = [];

        foreach ($this->rounds($user, $role)->take(10) as $one) {
            $address = $this->homes->home($one->listing_id)->fullAddress ?? 'A home';
            $sells = $this->owners->sells($user->id, $one->listing_id);
            $task = match (true) {
                $one->status === 'agreed' && ! $sells => ['Send the contract', 'good'], $one->proposed_id !== null && $sells => ['Your agent suggests an offer', 'good'], $one->stage() === 'choosing' && $one->offers->where('status', 'in')->isNotEmpty() => ['Offers closed. Choose now', 'warn'], default => null,
            };
            $task === null || $tasks[] = new Task($task[0], $address, 'Open', "/offers/{$one->id}", $task[1], 1);
        }

        return $tasks;
    }

    /** @return Collection<int, Round> */
    private function rounds(User $user, RoleContext $role): Collection
    {
        if (! in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::Seller], true) || ! $this->page->isOpen($user)) {
            return new Collection;
        }

        return Round::query()->with('offers')->whereIn('status', ['open', 'agreed'])->orderBy('ends_at')->limit(200)->get()->filter(fn (Round $one): bool => $this->owners->sells($user->id, $one->listing_id) || $this->homes->mayRun($user, $role, $one->listing_id));
    }
}
