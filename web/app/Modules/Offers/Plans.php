<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The plans of HQ for taking offers. Without a plan on sale it stays free. A plan of $0 is free too, and needs one press. */
final readonly class Plans
{
    public function __construct(private Till $till, private PublicHomes $homes) {}

    /** @return list<array{id: int, name: string, summary: string|null, points: list<string>, days: int, price: int}> cents */
    public function for(int $listingId): array
    {
        $home = $this->homes->find($listingId) ?? $this->homes->early($listingId);
        $kind = $home?->kind;
        $fits = array_filter($this->till->shelf('offers'), fn (array $one): bool => ($one['rule']['kinds'] ?? []) === [] || $kind === null || in_array($kind, $one['rule']['kinds'], true));
        $fits = array_filter($fits, fn (array $one): bool => ($one['rule']['types'] ?? []) === [] || $home === null || in_array($home->category, $one['rule']['types'], true));
        $plans = array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'summary' => $one['summary'], 'points' => $one['points'], 'days' => (int) $one['rule']['days'], 'price' => (int) $this->till->price($one['id'])], array_values($fits));
        usort($plans, fn (array $a, array $b): int => $a['price'] <=> $b['price']);

        return $plans;
    }

    /** @return array{name: string, until: string}|null the plan that runs for this home */
    public function now(int $listingId): ?array
    {
        $pass = DB::table('offer_passes')->where('listing_id', $listingId)->where('ends_at', '>', now())->orderByDesc('ends_at')->first();

        return $pass === null ? null : ['name' => (string) $pass->name, 'until' => CarbonImmutable::parse($pass->ends_at)->toIso8601String()];
    }

    /** Nothing to choose, or chosen already. */
    public function isReady(int $listingId): bool
    {
        return $this->now($listingId) !== null || $this->for($listingId) === [];
    }

    /** @return string|null where to pay, or null when it costs nothing and runs now */
    public function choose(User $user, ?RoleContext $role, int $listingId, string $address, int $planId): ?string
    {
        $plan = collect($this->for($listingId))->firstWhere('id', $planId) ?? throw ValidationException::withMessages(['plan' => 'This plan is not on sale any more. Choose another one.']);

        if ($this->now($listingId) !== null) {
            return null;
        }

        if ($plan['price'] === 0) {
            $this->start($listingId, $planId, $plan['name'], $plan['days'], 0, null);

            return null;
        }

        return $this->till->buy($user, $role, [new Order($planId, $listingId, $address)], "/offers/setup/{$listingId}?plan=1");
    }

    public function start(int $listingId, ?int $productId, string $name, int $days, int $cents, ?int $billId): void
    {
        // The same bill never starts it twice, also when the news comes twice.
        DB::table('offer_passes')->insertOrIgnore(['listing_id' => $listingId, 'product_id' => $productId, 'name' => mb_substr($name, 0, 60), 'bill_id' => $billId, 'cents' => $cents, 'ends_at' => now()->addDays(max(1, $days)), 'created_at' => now(), 'updated_at' => now()]);
    }
}
