<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\PrepaidPackages;
use App\Platform\Events\EventRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Seller Paid, before there is a listing (Wes, 30 December 2026). The owner buys, gives the home to an agent, and the agent lists it at no cost.
 * Nobody earns from the money until the home is listed, because an owner who does not use the package gets it back.
 */
final readonly class Shelf implements PrepaidPackages
{
    public function __construct(private Checkout $till, private Fees $fees, private EventRecorder $events, private Refunds $refunds) {}

    public function isOpen(User $user): bool
    {
        return $this->till->isOpen($user);
    }

    public function buy(User $user, string $place, string $address, string $kind, int $value, string $campaign, string $back, bool $settlement = false): string
    {
        $way = Campaign::tryFrom($campaign);
        $products = Product::query()->with('prices')->where(['kind' => Kind::Listing->value, 'is_on' => true])->orderBy('position')->orderBy('id')->get();
        $product = $way === null || $way->isRental() ? null : PublishController::pick($products, $way, false, $kind, 'seller');

        if ($product === null) {
            throw ValidationException::withMessages(['package' => 'Choose a package.']);
        }

        if (Prepaid::ready()->where(['user_id' => $user->id, 'place' => $place])->exists()) {
            throw ValidationException::withMessages(['package' => 'You have a paid package for this home already.']);
        }

        $this->till->clearPlace($user->id, $place);

        // The owner pays, never an agency, also when the same person works for one.
        return $this->till->buy($user, null, [new Order($product->id, null, $address, $value, place: $place, back: $back)], $back, settlement: $settlement);
    }

    public function settlement(User $user): ?array
    {
        return app(Settlement::class)->choice($user);
    }

    public function of(int $userId, string $place): ?array
    {
        $one = Prepaid::ready()->with(['product', 'bill', 'line'])->where(['user_id' => $userId, 'place' => $place])->latest('id')->first();

        return $one === null ? null : ['name' => $one->product->name, 'bill' => $one->bill_id, 'on' => (string) $one->paid_at?->toDateString(), 'paid' => $one->bill->total, 'rest' => max(0, (int) $one->line->full_amount - $one->line->amount), 'back' => max(0, $one->bill->total - $one->bill->refunded), 'lender' => str_starts_with((string) $one->bill->intent, Settlement::MARK)];
    }

    public function giveBack(User $user, string $place): int
    {
        return DB::transaction(function () use ($user, $place): int {
            $one = Prepaid::ready()->with('bill')->where(['user_id' => $user->id, 'place' => $place])->latest('id')->lockForUpdate()->first();
            // The agent may list the home in the same second. Then the package is used.
            $one ?? throw ValidationException::withMessages(['package' => 'This package is used, or the money went back already.']);
            $cents = $one->bill->total - $one->bill->refunded;
            $cents > 0 ? $this->refunds->give($one->bill, $cents, 'The package was never used', $user) : $one->update(['used_at' => now()]);

            return max(0, $cents);
        });
    }

    public function names(array $userIds): array
    {
        return Prepaid::ready()->with('product')->whereIn('user_id', $userIds)->orderBy('id')->get()->mapWithKeys(fn (Prepaid $one): array => ["{$one->user_id}#{$one->place}" => $one->product->name])->all();
    }

    /** The home is listed now, so the package starts, and from here on it is like any other. */
    public function start(Prepaid $one, int $listingId, int $value): FeePlan
    {
        $one->update(['listing_id' => $listingId, 'used_at' => now()]);
        $one->line->update(['subject_id' => $listingId]);
        $this->fees->start($one->line->refresh(), $one->bill);
        // The price of the package goes by the price of the home. A higher one than the owner typed costs the difference.
        $value > 0 && $this->fees->priced($listingId, $value);
        $one->bill->total > 0 && $this->events->record(new Received($one->bill_id));

        return FeePlan::query()->where('bill_line_id', $one->bill_line_id)->firstOrFail();
    }
}
