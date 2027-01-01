<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\StripeVersion;
use App\Platform\Features\Features;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The guest pays on the page of the owner's own Stripe account, and comes back to us by itself.
 * The payment is made in the owner's account: SRE is not the seller, takes no part of it, and never holds it.
 * Off until a lawyer says that showing it keeps SRE an advertiser.
 */
final readonly class OwnerStripe
{
    /** Minutes that the nights wait for a guest who is paying. Stripe allows no less than thirty. */
    public const HOLD = 32;

    /** The start of an account number of a made-up owner. Its guests pay into our own test account of Stripe, with a test card. */
    public const SAMPLE = 'sample-';

    public function __construct(private Credentials $credentials, private Features $features, private Application $app) {}

    public function isOn(): bool
    {
        $key = $this->credentials->for('stripe')['secret_key'] ?? null;

        // A test server never moves real money.
        return $this->features->enabled('stays.pay-path') && $key !== null && ($this->app->isProduction() || ! str_contains($key, '_live_'));
    }

    public function isReady(int $ownerId): bool
    {
        $id = $this->isOn() ? DB::table('stay_accounts')->where(['user_id' => $ownerId, 'is_ready' => true])->value('stripe_id') : null;

        return is_string($id) && (! str_starts_with($id, self::SAMPLE) || $this->isTest());
    }

    /** @return 'ready'|'open'|null what the owner sees: takes cards, can connect, or nothing at all */
    public function state(int $ownerId): ?string
    {
        return $this->isOn() ? ($this->isReady($ownerId) ? 'ready' : 'open') : null;
    }

    private function isTest(): bool
    {
        return ! $this->app->isProduction() && str_contains($this->credentials->for('stripe')['secret_key'] ?? '', '_test_');
    }

    /** The page of Stripe where the owner opens an own account, or finishes it. */
    public function connect(User $owner): string
    {
        $id = DB::table('stay_accounts')->where('user_id', $owner->id)->value('stripe_id');

        if (! is_string($id) || str_starts_with($id, self::SAMPLE)) {
            DB::table('stay_accounts')->where('user_id', $owner->id)->delete();
            $id = (string) $this->http()->withHeaders(['Idempotency-Key' => "stay-owner-{$owner->id}-".substr(hash('sha256', (string) config('app.key')), 0, 8)])->asForm()->post('https://api.stripe.com/v1/accounts', ['type' => 'standard', 'country' => 'AU', 'email' => $owner->email, 'metadata' => ['stay_owner' => (string) $owner->id]])->throw()->json('id');
            DB::table('stay_accounts')->insertOrIgnore(['user_id' => $owner->id, 'stripe_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return (string) $this->http()->asForm()->post('https://api.stripe.com/v1/account_links', ['account' => $id, 'type' => 'account_onboarding', 'refresh_url' => url('/host/guests?stripe=again'), 'return_url' => url('/host/guests?stripe=back')])->throw()->json('url');
    }

    /** Asks Stripe whether this owner can take payments now. */
    public function look(int $ownerId): bool
    {
        $id = DB::table('stay_accounts')->where('user_id', $ownerId)->value('stripe_id');

        if (! is_string($id) || ! $this->isOn()) {
            return false;
        }

        if (str_starts_with($id, self::SAMPLE)) {
            return $this->isReady($ownerId);
        }

        $isReady = $this->http()->get("https://api.stripe.com/v1/accounts/{$id}")->json('charges_enabled') === true;
        DB::table('stay_accounts')->where('user_id', $ownerId)->update(['is_ready' => $isReady, 'looked_at' => now(), 'updated_at' => now()]);

        return $isReady;
    }

    /** The page to pay for a booking, in the owner's account. Its address. */
    public function page(StayTrip $trip, int $cents): string
    {
        try {
            $session = $this->open($trip, $cents, "stay-trip-{$trip->id}", url("/stays/{$trip->stay->slug}?arrive={$trip->arrive->toDateString()}&leave={$trip->leave->toDateString()}&guests={$trip->guests}"));
        } catch (Throwable $problem) {
            report($problem);
            $trip->delete();

            throw ValidationException::withMessages(['trip' => 'The payment page of the owner does not open now. Please try again in a minute.']);
        }

        $trip->update(['session' => $session['id']]);

        return $session['url'];
    }

    /**
     * @param  string  $once  the same words never make a second page
     * @return array{id: string, url: string}
     */
    public function open(StayTrip $trip, int $cents, string $once, string $back): array
    {
        $session = $this->http($this->account($trip))->withHeaders(['Idempotency-Key' => "{$once}-".substr(hash('sha256', (string) config('app.key')), 0, 8)])->asForm()->post('https://api.stripe.com/v1/checkout/sessions', [
            'mode' => 'payment', 'client_reference_id' => "stay-trip-{$trip->id}", 'customer_email' => $trip->guest->email, 'expires_at' => now()->addMinutes(self::HOLD - 1)->getTimestamp(),
            'success_url' => url("/trips/{$trip->id}?paid=1"), 'cancel_url' => $back,
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'aud', 'unit_amount' => $cents, 'product_data' => ['name' => "{$trip->stay->name()}, {$trip->days()}"]]]],
            'metadata' => ['stay_trip' => (string) $trip->id],
        ])->throw()->json();

        return ['id' => (string) $session['id'], 'url' => (string) $session['url']];
    }

    /** @return array{state: 'paid'|'open'|'gone', cents: int} what Stripe says, never what the address of a page says */
    public function ask(StayTrip $trip, string $id): array
    {
        $session = $this->http($this->account($trip))->get("https://api.stripe.com/v1/checkout/sessions/{$id}")->throw()->json();
        $isOurs = ($session['client_reference_id'] ?? null) === "stay-trip-{$trip->id}" && ($session['currency'] ?? null) === 'aud';

        return ['state' => $isOurs && ($session['payment_status'] ?? '') === 'paid' ? 'paid' : (($session['status'] ?? '') === 'open' ? 'open' : 'gone'), 'cents' => (int) ($session['amount_total'] ?? 0)];
    }

    public function close(StayTrip $trip, string $id): bool
    {
        return $this->http($this->account($trip))->asForm()->post("https://api.stripe.com/v1/checkout/sessions/{$id}/expire")->json('status') === 'expired';
    }

    /** Back to the card that paid. A second press for the same money sends nothing twice. */
    public function refund(StayTrip $trip, Payment $payment, int $cents): void
    {
        $account = $this->account($trip);
        $intent = $this->http($account)->get("https://api.stripe.com/v1/checkout/sessions/{$payment->session}")->throw()->json('payment_intent');
        $this->http($account)->withHeaders(['Idempotency-Key' => "stay-back-{$payment->id}-{$payment->back}-{$cents}-".substr(hash('sha256', (string) config('app.key')), 0, 8)])->asForm()->post('https://api.stripe.com/v1/refunds', ['payment_intent' => $intent, 'amount' => $cents, 'metadata' => ['stay_trip' => (string) $trip->id]])->throw();
    }

    /** Null is our own test account, and only for a made-up owner on a test server. */
    private function account(StayTrip $trip): ?string
    {
        $id = (string) DB::table('stay_accounts')->where('user_id', $trip->stay->user_id)->value('stripe_id');
        $isSample = str_starts_with($id, self::SAMPLE);
        abort_if($id === '' || ($isSample && ! $this->isTest()), 503);

        return $isSample ? null : $id;
    }

    private function http(?string $as = null): PendingRequest
    {
        $key = $this->credentials->for('stripe')['secret_key'] ?? abort(503);

        return Http::withToken($key)->withHeaders(['Stripe-Version' => StripeVersion::NOW, ...($as === null ? [] : ['Stripe-Account' => $as])])->timeout(25)->connectTimeout(6)->withoutRedirecting();
    }
}
