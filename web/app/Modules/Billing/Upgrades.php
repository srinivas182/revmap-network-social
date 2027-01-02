<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

/** From Basic to a normal package, for the difference (Wes, 2 January 2027). Everything that Basic does not have opens with it. */
final readonly class Upgrades
{
    public function __construct(private HomesToPublish $homes, private PublicHomes $live, private OpenTimes $times, private HomeOwners $owners) {}

    public function mayBuy(User $user, ?RoleContext $role, int $listingId): bool
    {
        return isset($this->times->sales($user, $role)[$listingId]) || $this->owners->sells($user->id, $listingId);
    }

    /** @return array{order: Order, name: string, points: list<string>, full: int, paid: int, pay: int}|null null when there is nothing to upgrade, or no normal package to go to; sums in cents */
    public function of(int $listingId, ?RoleContext $role): ?array
    {
        $plan = FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'running'])->latest('id')->first();
        $home = $this->live->find($listingId);
        $value = $this->homes->value($listingId);

        if ($plan === null || $home === null || $value === null || Rule::from($plan->rule)->campaign?->isPlain() !== true) {
            return null;
        }

        $products = Product::query()->with('prices')->where(['kind' => Kind::Listing->value, 'is_on' => true])->orderBy('position')->orderBy('id')->get();
        $product = PublishController::pick($products, Campaign::NORMAL, false, $home->kind, $role?->role === Role::Seller ? 'seller' : 'agent');
        $full = $product?->price()?->forHome($value, Campaign::NORMAL);

        if ($product === null || $full === null) {
            return null;
        }

        // What Basic cost at its full price counts, so a discount that was given stays with the home.
        $paid = (int) ($plan->rule['most'] ?? $plan->total);

        return [
            'order' => new Order($product->id, $listingId, $this->homes->addresses([$listingId])[$listingId] ?? '', $value, up: $plan->id, paid: $paid),
            'name' => $product->name, 'points' => $product->points, 'full' => $full, 'paid' => $paid, 'pay' => max(0, $full - $paid),
        ];
    }
}
