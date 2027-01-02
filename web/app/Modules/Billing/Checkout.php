<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Packages;
use App\Modules\Billing\Contracts\Till;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** The till: makes an order and sends the person to Stripe's own page. */
final class Checkout implements Packages, Till
{
    public const PAID = 'You paid for this already. Thank you. It is in order now, so you do not pay again.';

    public function __construct(private readonly Features $features, private readonly Settings $settings, private readonly Stripe $stripe, private readonly Book $book) {}

    public function isOpen(?User $user = null): bool
    {
        return $this->features->enabled('billing.on', $user) && $this->stripe->isReady() && filled($this->settings->get('billing.seller-name')) && (! $this->settings->get('billing.gst') || filled($this->settings->get('billing.seller-abn')));
    }

    public function needed(?int $agencyId, bool $rental, string $kind): bool
    {
        // While SRE cannot take money, no home is held back. A kind without a package waits until HQ adds one.
        return $this->features->enabled('billing.packages') && $this->isOpen() && $this->onSale(Kind::Listing)->isNotEmpty();
    }

    public function gift(?string $package): ?int
    {
        return is_numeric($package) ? Product::query()->find((int) $package)?->rules()->gift : null;
    }

    public function names(array $ids): array
    {
        return Product::query()->whereKey(array_filter($ids, is_numeric(...)))->pluck('name', 'id')->mapWithKeys(fn (string $name, int|string $id): array => [(string) $id => $name])->all();
    }

    public function shelf(string $kind): array
    {
        return array_values($this->onSale(Kind::from($kind))->map(fn (Product $one): array => [
            'id' => $one->id, 'name' => $one->name, 'summary' => $one->summary, 'points' => $one->points, 'words' => $one->rules()->words(), 'rule' => $one->rules()->toArray(),
            'from' => $one->price()?->forPostcode(), 'various' => count($one->price()->rows ?? []) > 1, 'later' => ($rises = $one->rises()) === null ? null : ['cents' => (int) $rises->forPostcode(), 'on' => $rises->starts_on->toDateString()],
        ])->all());
    }

    public function price(int $productId, ?int $value = null, ?string $postcode = null): ?int
    {
        $product = Product::query()->with('prices')->where('is_on', true)->find($productId);
        $price = $product?->price();

        return match ($product?->kind) {
            Kind::Listing => $value === null ? null : $price?->forHome($value, $product->rules()->campaign), null => null, default => $price?->forPostcode($postcode),
        };
    }

    public function buy(User $user, ?RoleContext $role, array $orders, string $back, ?string $code = null, bool $monthly = false, bool $keep = false, bool $settlement = false): string
    {
        if (! $this->isOpen($user)) {
            throw ValidationException::withMessages(['order' => 'Paying online is not open yet.']);
        }

        if ($settlement && ! app(Settlement::class)->isOpen($user)) {
            throw ValidationException::withMessages(['order' => 'Pay at settlement is not open now. Please pay by card.']);
        }

        // An agent who pays by card in the own login pays alone, so the invoice has the name of the agent (Hitesh, 2 January 2027). A package says who pays before.
        $kind = Product::query()->whereKey($orders[0]->productId ?? 0)->value('kind');
        $isShared = $kind === Kind::Credits;
        $isAgents = in_array($kind, [Kind::Boost, Kind::Featured], true) || ($orders[0]->up ?? null) !== null;
        $role = $isAgents && ! $monthly && $role?->agencyId !== null && in_array($role->role, [Role::Agent, Role::PropertyManager], true) ? $role->paying() : $role;
        $payer = Payer::for($user, $role, $isShared);

        if (Bill::query()->where(['payer_id' => $payer->id, 'status' => 'late'])->exists()) {
            throw ValidationException::withMessages(['order' => 'An earlier invoice is overdue. Please pay it first, in Billing.']);
        }

        // Before the new order starts to be written: what Stripe tells us here must stay, also when this order stops.
        $kind === null || $this->clear($kind, array_values(array_filter(array_map(fn (Order $one): ?int => $one->subjectId, $orders))));

        if ($monthly) {
            DB::transaction(fn () => $this->book->account($this->write($user, $payer, $role, $orders, $code, later: true), Payer::query()->lockForUpdate()->findOrFail($payer->id)));

            return url('/listings');
        }

        $bill = DB::transaction(fn (): Bill => $this->write($user, $payer, $role, $orders, $code, $settlement));

        if ($bill->total > 0 && $settlement && $bill->kind === Kind::Listing) {
            return app(Settlement::class)->ask($bill, $user);
        }

        if ($bill->total === 0) {
            $this->book->settle($bill->id, null);

            return url($back);
        }

        return $this->pay($bill, $back, $keep);
    }

    public function raise(User $user, ?RoleContext $role, int $home, string $address, int $cents, int $raise, ?int $base, string $back): string
    {
        // It has no price of its own, so it never stands on a shelf. The days are 0: that is how it is found.
        $product = Product::query()->where('kind', Kind::Boost->value)->whereRaw("(rule->>'days')::int = 0")->first() ?? Product::query()->create(['kind' => Kind::Boost, 'name' => 'SNB raise', 'is_on' => true, 'position' => 900, 'rule' => (new Rule(days: 0))->toArray()]);

        return $this->buy($user, $role, [new Order($product->id, $home, $address, cents: $cents, raise: $raise, base: $base)], $back);
    }

    public function again(string $kind, int $subjectId, array $orders, int $most): bool
    {
        $old = Bill::query()->with('payer')->where(['kind' => $kind, 'status' => 'paid'])->whereHas('lines', fn ($line) => $line->where('subject_id', $subjectId))->latest('id')->first();
        $payer = $old?->payer;
        $user = $old === null ? null : User::query()->whereKey($old->user_id)->first();

        // Only a card answers at once. A bank account can take days, and the place is not held that long.
        if ($old === null || $user === null || ($payer->method['type'] ?? null) !== 'card' || ! $this->isOpen($user) || Bill::query()->where(['payer_id' => $old->payer_id, 'status' => 'late'])->exists()) {
            return false;
        }

        $bill = DB::transaction(function () use ($old, $user, $orders, $most): ?Bill {
            $bill = rescue(fn (): Bill => $this->write($user, $old->payer, null, $orders, null), report: false);

            if ($bill !== null && ($bill->total > $most || $bill->total < 50)) {
                $bill->update(['status' => 'cancelled']);

                return null;
            }

            $bill?->update(['agency_id' => $old->agency_id]);

            return $bill;
        });
        $bill !== null && ChargeAgain::dispatch($bill->id)->afterCommit();

        return $bill !== null;
    }

    public function keepsCard(string $kind, int $subjectId): bool
    {
        $bill = Bill::query()->with('payer')->where(['kind' => $kind, 'status' => 'paid'])->whereHas('lines', fn ($line) => $line->where('subject_id', $subjectId))->latest('id')->first();

        return ($bill?->payer->method['type'] ?? null) === 'card';
    }

    /**
     * Stripe can refuse one way to pay that is not switched on there, or a customer from before the keys changed.
     * A card always works, so the second try is with a card only and a new customer.
     *
     * @param  list<string>  $ways
     * @return array<string, mixed>
     */
    private function page(Bill $bill, array $ways, string $back, ?string $again, int $later): array
    {
        try {
            return $this->session($bill, $ways, $back, $again, $later);
        } catch (StripeRefused $problem) {
            if (in_array($problem->status, [401, 403], true)) {
                throw $problem;
            }

            report($problem);
            $bill->payer->update(['stripe_customer' => null]);

            return $this->session($bill, ['card'], $back, $again, $later);
        }
    }

    /**
     * @param  list<string>  $ways
     * @return array<string, mixed>
     */
    private function session(Bill $bill, array $ways, string $back, ?string $again, int $later): array
    {
        $payer = $bill->payer;
        $payer->stripe_customer ?? $payer->update(['stripe_customer' => $this->stripe->post('customers', ['name' => $payer->name, 'email' => $payer->email, 'metadata' => ['payer' => $payer->id]], "payer-{$payer->id}-".Str::random(6))['id']]);

        return $this->stripe->post('checkout/sessions', [
            'mode' => 'payment', 'customer' => $bill->payer->stripe_customer, 'client_reference_id' => $bill->id, 'expires_at' => now()->addMinutes(31)->getTimestamp(),
            'success_url' => url("/billing/{$bill->id}/done"), 'cancel_url' => url($back), 'allowed_payment_method_types' => $ways, 'metadata' => ['bill' => $bill->id],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'aud', 'unit_amount' => $bill->total, 'product_data' => ['name' => mb_substr($bill->words(), 0, 240)]]]],
            'payment_intent_data' => ['description' => mb_substr($bill->words(), 0, 240), 'metadata' => ['bill' => $bill->id, 'try' => 'page']],
            'payment_method_options' => $again === null ? null : array_intersect_key(['card' => ['setup_future_usage' => $again], 'au_becs_debit' => ['setup_future_usage' => $again], 'payto' => ['setup_future_usage' => $again, 'mandate_options' => ['amount' => max($later, $bill->total), 'amount_type' => 'maximum', 'payment_schedule' => 'adhoc']]], array_flip($ways)),
        ], "bill-{$bill->id}-page-".Str::random(12));
    }

    /** Opens Stripe's page for a new order, or for an invoice that is still to be paid. */
    public function pay(Bill $bill, string $back, bool $keep = false): string
    {
        // Paying the rest later needs a yes to use the same card or account again.
        $later = (int) $bill->lines->sum(fn (BillLine $line): int => max(0, (int) $line->full_amount - $line->amount));
        $again = $later > 0 || $bill->status !== 'cart' || $keep ? 'off_session' : null;
        $ways = array_values(array_filter(['card', $this->settings->get('billing.payto') ? 'payto' : null, $this->settings->get('billing.debit') && $bill->kind === Kind::Listing ? 'au_becs_debit' : null]));

        try {
            $session = $this->page($bill, $ways, $back, $again, $later);
        } catch (Throwable $problem) {
            report($problem);
            $this->book->drop($bill->id);

            throw ValidationException::withMessages(['order' => 'The payment page did not open. Nothing was paid. Please try again in a moment.'.($this->stripe->isTest() && $problem instanceof StripeRefused ? " For the SRE team, Stripe says: {$problem->getMessage()}" : '')]);
        }

        // While the person is paying, we do not try the saved card as well.
        $bill->update(['session' => $session['id'], 'try_at' => null]);

        return (string) $session['url'];
    }

    public function giveBack(string $kind, int $subjectId, string $reason): void
    {
        $bill = Bill::query()->where(['kind' => $kind, 'status' => 'paid'])->whereHas('lines', fn ($line) => $line->where('subject_id', $subjectId)->whereNotNull('full_amount'))->latest('id')->first();
        $amount = (int) $bill?->lines()->where('subject_id', $subjectId)->sum('amount');
        $bill !== null && $amount > 0 && app(Refunds::class)->give($bill, $amount, $reason, null);
    }

    /** @return Collection<int, Product> */
    private function onSale(Kind $kind): Collection
    {
        return Product::query()->with('prices')->where(['kind' => $kind->value, 'is_on' => true])->orderBy('position')->orderBy('id')->get()->filter(fn (Product $one): bool => $one->price() !== null && ! $one->rules()->isOver())->values();
    }

    /**
     * @param  list<Order>  $orders
     * @param  bool  $isWhole  all of it now, because a lender pays once
     * @param  bool  $later  on the monthly bill, which costs a little more
     */
    private function write(User $user, Payer $payer, ?RoleContext $role, array $orders, ?string $code, bool $isWhole = false, bool $later = false): Bill
    {
        $products = Product::query()->with('prices')->where('is_on', true)->whereKey(array_map(fn (Order $one): int => $one->productId, $orders))->get()->keyBy('id');
        $kind = $products->first()->kind ?? throw ValidationException::withMessages(['order' => 'This is not on sale any more.']);
        $subjects = array_values(array_filter(array_map(fn (Order $one): ?int => $one->subjectId, $orders)));
        sort($subjects);
        // Two people in one office may press at the same moment.
        array_map(fn (int $id) => DB::select('select pg_advisory_xact_lock(hashtext(?))', ["billing.{$kind->value}.{$id}"]), $subjects);
        $this->clear($kind, $subjects);
        $coupon = $this->coupon($user, $code, $products);
        $lines = [];
        $was = 0;

        foreach ($orders as $order) {
            $product = $products[$order->productId] ?? null;
            $fee = $product === null || $product->kind !== $kind ? null : ($order->cents !== null && $kind === Kind::Boost && $product->rules()->days === 0 ? $order->cents : ($kind === Kind::Listing ? ($order->value === null ? null : $product->price()?->forHome($order->value, $product->rules()->campaign)) : $product->price()?->forPostcode($order->postcode)));

            if ($product === null || $fee === null) {
                throw ValidationException::withMessages(['order' => "There is no price for {$order->words} yet."]);
            }

            // From Basic to a normal package: only the difference, and all of it now.
            $fee = $order->up === null ? $fee : max(0, $fee - $order->paid);
            $fee = intdiv($fee * $order->times * (100 - $order->off) + 50, 100);
            $extra = $later ? (int) $this->settings->get('billing.account-fee') : 0;
            $fee = self::later($fee, $extra);
            // Who sells the own home pays all of it at the start (Wes, 2 January 2027).
            $isSeller = $kind === Kind::Listing && ($order->place !== null || $role?->role === Role::Seller);
            $rule = $isWhole || $isSeller || $order->up !== null ? Rule::from([...$product->rules()->toArray(), 'first' => 100]) : $product->rules();
            $was += $rule->first($fee);
            $fee = $coupon?->percent !== null && in_array($coupon->product_id, [null, $product->id], true) ? intdiv($fee * (100 - $coupon->percent) + 50, 100) : $fee;
            $full = $rule->full($fee);
            $first = $rule->first($fee);
            $lines[] = ['product_id' => $product->id, 'subject_id' => $order->subjectId, 'words' => mb_substr("{$product->name}: {$order->words}".($order->up === null ? '' : ' (the difference, up from Basic)').($extra === 0 ? '' : ", with {$extra}% admin fee").($first < $full ? ' (first payment)' : ''), 0, 250), 'amount' => $first, 'full_amount' => $full, 'rule' => [...$rule->toArray(), ...($extra === 0 ? [] : ['fee' => $extra]), ...($order->up === null ? [] : ['up' => $order->up]), ...($order->raise === null ? [] : ['raise' => $order->raise, 'base' => $order->base]), 'most' => $rule->full((int) ($product->kind === Kind::Listing ? $product->price()?->forHome((int) $order->value, $rule->campaign) : $fee)), ...($product->kind === Kind::Listing ? ['social' => $product->price()?->social((int) $order->value)] : [])]];
        }

        // A fixed amount comes off what is paid now.
        $off = (int) $coupon?->amount;

        foreach (array_keys($lines) as $at) {
            $less = in_array($coupon?->product_id, [null, $lines[$at]['product_id']], true) ? min($off, $lines[$at]['amount']) : 0;
            $lines[$at]['amount'] -= $less;
            $lines[$at]['full_amount'] -= $less;
            $off -= $less;
        }

        $total = array_sum(array_column($lines, 'amount'));
        $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $user->id, 'agency_id' => $role?->agencyId, 'kind' => $kind, 'total' => $total, 'gst' => $this->book->gst($total), 'coupon_id' => $coupon?->id, 'discount' => $was - $total]);
        $made = $bill->lines()->createMany($lines);

        foreach ($orders as $at => $order) {
            $order->place === null || Prepaid::query()->create(['user_id' => $user->id, 'bill_id' => $bill->id, 'bill_line_id' => $made[$at]->id, 'product_id' => $order->productId, 'place' => $order->place, 'address' => mb_substr($order->words, 0, 250), 'back' => (string) $order->back]);
        }

        return $bill->load('lines');
    }

    /** What it costs when somebody pays later, in cents. An admin fee for the 30 day account, 5% (Wes, 1 January 2027). */
    public static function later(int $cents, int $extra): int
    {
        return intdiv($cents * (100 + $extra) + 50, 100);
    }

    /** @param Collection<int, Product> $products */
    private function coupon(User $user, ?string $code, Collection $products): ?Coupon
    {
        if (blank($code) || ! $this->features->enabled('billing.codes', $user)) {
            return null;
        }

        $coupon = Coupon::query()->where('code', Str::upper(trim((string) $code)))->lockForUpdate()->first();
        $problem = $coupon === null ? 'We do not know this code.' : ($coupon->problem() ?? ($coupon->product_id !== null && ! $products->has($coupon->product_id) ? 'This code is for another package.' : null));

        return $problem === null ? $coupon : throw ValidationException::withMessages(['code' => $problem]);
    }

    /**
     * An order for the same thing that was left open is closed first, so it can never be paid as well.
     *
     * @param  list<int>  $subjects
     */
    public function clear(Kind $kind, array $subjects): void
    {
        $this->close(Bill::query()->where('kind', $kind->value)->whereIn('status', ['cart', 'moving', 'lender'])->whereHas('lines', fn ($line) => $line->whereIn('subject_id', $subjects))->get());
    }

    /** The same for a home that is not listed yet. */
    public function clearPlace(int $userId, string $place): void
    {
        $this->close(Bill::query()->whereIn('status', ['cart', 'moving', 'lender'])->whereIn('id', Prepaid::query()->select('bill_id')->where(['user_id' => $userId, 'place' => $place]))->get());
    }

    /** @param Collection<int, Bill> $bills */
    private function close(Collection $bills): void
    {
        foreach ($bills as $old) {
            if ($old->status === 'lender') {
                app(Settlement::class)->gone($old->id);
                $old->update(['status' => 'cancelled']);

                continue;
            }

            $isOpen = $old->status === 'cart' && ($old->session === null || rescue(fn (): bool => $this->stripe->post("checkout/sessions/{$old->session}/expire", [], "close-{$old->session}")['status'] === 'expired', fn (): bool => rescue(fn (): bool => $this->stripe->get("checkout/sessions/{$old->session}")['status'] === 'expired', false, false), false));

            if (! $isOpen) {
                // The person paid, and the news of it has not come. We ask Stripe ourselves, so nobody pays twice or waits.
                $page = $old->session === null ? [] : rescue(fn (): array => $this->stripe->get('checkout/sessions/'.rawurlencode($old->session)), [], false);
                $news = rescue(fn (): string => NewsController::look($old, (string) ($page['payment_intent'] ?? ''), $this->stripe, $this->book), 'waiting');

                throw ValidationException::withMessages(['order' => $old->refresh()->status === 'paid' ? self::PAID : ($news === 'moving' ? 'Your bank is sending the money now. We tell you when it arrives.' : 'This is being paid right now. Please look again in a minute.')]);
            }

            $old->update(['status' => 'cancelled']);
        }
    }
}
