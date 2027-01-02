<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Contracts\Foundation\Application;

/**
 * Stripe pays each member. The money goes from the Stripe account of SRE to the Stripe account of the member,
 * and from there to their bank. Every step asks first what Stripe already has, so nobody is paid twice.
 */
final readonly class StripeWay implements Way
{
    public function __construct(private StripeConnect $stripe, private Credentials $credentials, private Cashier $cashier, private Application $app) {}

    public function key(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
    }

    public function missing(): ?string
    {
        return match (true) {
            $this->credentials->for('stripe-connect') === null => 'Stripe payouts, in Integrations.',
            $this->credentials->for('stripe') === null => 'Stripe, in Integrations.',
            // A test server never moves real money.
            $this->stripe->isLive() && ! $this->app->isProduction() => 'Test keys of Stripe. This is a test server, and it never sends real money.',
            default => null,
        };
    }

    /** The page of Stripe where a member says who they are and gives their bank account. */
    public function join(Profile $profile, User $user): string
    {
        if ($profile->stripe_id !== null && $this->look($profile) === false) {
            $profile->update(['stripe_id' => null, 'stripe_at' => null]);
        }

        // Someone who is ready already goes to their own small page there, to change the bank account.
        if ($profile->stripe_at !== null) {
            return (string) $this->stripe->post("accounts/{$profile->stripe_id}/login_links", [], "login-{$profile->id}-".now()->getTimestamp())['url'];
        }

        if ($profile->stripe_id === null) {
            $profile->update(['stripe_id' => $this->open($profile, $user), 'stripe_at' => null, 'stripe_note' => null]);
        }

        return (string) $this->stripe->post('account_links', ['account' => (string) $profile->stripe_id, 'type' => 'account_onboarding', 'refresh_url' => url('/payout/stripe/again'), 'return_url' => url('/payout/stripe/back')], "link-{$profile->id}-".now()->getTimestamp())['url'];
    }

    /** Asks Stripe whether this member can be paid. False when Stripe does not know the account, such as after a change of our own account. */
    public function look(Profile $profile): bool
    {
        try {
            $found = $this->stripe->get("accounts/{$profile->stripe_id}");
        } catch (Refused) {
            return false;
        }

        $isReady = self::isReady($found);
        $asks = (array) ($found['requirements']['currently_due'] ?? []);
        $profile->update([
            'stripe_at' => $isReady ? ($profile->stripe_at ?? now()) : null,
            'stripe_note' => $isReady ? null : ($asks === [] ? 'Stripe still checks your details.' : 'Stripe needs a little more from you.'),
        ]);

        return true;
    }

    public function send(Batch $batch): void
    {
        foreach ($batch->withdrawals()->where('status', 'sending')->orderBy('id')->get() as $one) {
            $account = $this->account($one);

            if ($account === null) {
                $this->cashier->fail($one, 'Stripe needs something from you before it can pay you. Open your details and press Go on at Stripe.');

                continue;
            }

            $this->transfer($one, $account, $batch);
            $this->payOut($one, $account);
        }

        $batch->withdrawals()->where('status', 'sending')->update(['status' => 'sent', 'sent_at' => now()]);
        $isEmpty = $batch->withdrawals()->where('status', 'sent')->doesntExist();
        $batch->update($isEmpty ? ['status' => 'done', 'done_at' => now(), 'problem' => null] : ['status' => 'sent', 'sent_at' => now(), 'problem' => null]);
    }

    public function follow(Batch $batch): void
    {
        foreach ($batch->withdrawals()->where('status', 'sent')->orderBy('id')->get() as $one) {
            $this->late($one);
        }
    }

    public function late(Withdrawal $one): void
    {
        $account = $one->to['stripe'] ?? null;

        if ($one->payout_id === null || $account === null) {
            return;
        }

        $state = (string) ($this->stripe->get("payouts/{$one->payout_id}", as: $account)['status'] ?? '');

        if ($state === 'paid') {
            $this->cashier->arrived($one);
        } elseif (in_array($state, ['failed', 'canceled'], true)) {
            // First back to SRE, then back to the wallet. When Stripe says no, a person at SRE looks at it.
            $this->takeBack($one);
            $this->cashier->fail($one, 'Your bank sent the money back. Please check your bank account at Stripe.');
        }
    }

    /** Only when no money left SRE yet. */
    public function stop(Batch $batch): void
    {
        foreach ($batch->withdrawals()->where('status', 'sending')->get() as $one) {
            if ($one->transfer_id !== null || $this->foundTransfer($one) !== null) {
                throw new Refused("Stripe already has {$one->number()}, so this cannot be taken back. Press Try again.");
            }
        }
    }

    /** The account of the member at Stripe, when it can be paid now. */
    private function account(Withdrawal $one): ?string
    {
        $id = $one->to['stripe'] ?? null;

        // Money that is already there goes on, also when the member left Stripe unfinished in between.
        return $id !== null && ($one->transfer_id !== null || self::isReady($this->stripe->get("accounts/{$id}"))) ? $id : null;
    }

    private function transfer(Withdrawal $one, string $account, Batch $batch): void
    {
        if ($one->transfer_id !== null) {
            return;
        }

        $id = $this->foundTransfer($one) ?? $this->firmly($one, 'money', 'transfers', ['amount' => $one->net, 'currency' => 'aud', 'destination' => $account, 'transfer_group' => $one->request_id, 'description' => "SRE {$one->number()}", 'metadata' => ['number' => $one->number(), 'batch' => $batch->number()]]);
        $one->update(['transfer_id' => $id]);
    }

    private function payOut(Withdrawal $one, string $account): void
    {
        if ($one->payout_id !== null) {
            return;
        }

        foreach ($this->stripe->get('payouts', ['limit' => 100], $account)['data'] ?? [] as $theirs) {
            if (($theirs['metadata']['request'] ?? null) === $one->request_id) {
                $one->update(['payout_id' => (string) $theirs['id']]);

                return;
            }
        }

        try {
            $one->update(['payout_id' => $this->firmly($one, 'bank', 'payouts', ['amount' => $one->net, 'currency' => 'aud', 'statement_descriptor' => 'SRE '.$one->number(), 'metadata' => ['number' => $one->number(), 'request' => $one->request_id]], $account)]);
        } catch (Refused $no) {
            // One member with a wrong bank account never holds up the others.
            $this->takeBack($one);
            $this->cashier->fail($one, 'Stripe could not pay your bank account. Please check it at Stripe.');
        }
    }

    /**
     * A clear no counts as one try, so the next press asks Stripe again and does not get the old answer.
     *
     * @param  array<string, mixed>  $with
     */
    private function firmly(Withdrawal $one, string $step, string $path, array $with, ?string $as = null): string
    {
        try {
            return (string) $this->stripe->post($path, $with, "{$one->request_id}-{$step}-{$one->tries}", $as)['id'];
        } catch (Refused $no) {
            $one->update(['tries' => $one->tries + 1]);

            throw $no->why === 'balance_insufficient' && $as === null && $step === 'money' ? new Refused("There is not enough money in the Stripe account of SRE for {$one->number()}, ".Cashier::money($one->net).'. Add money there, then press Try again. Nobody is paid twice.', $no->why) : new Refused("Stripe said no to {$one->number()}: {$no->getMessage()}", $no->why);
        }
    }

    private function foundTransfer(Withdrawal $one): ?string
    {
        $found = $this->stripe->get('transfers', ['transfer_group' => $one->request_id, 'limit' => 1])['data'][0] ?? null;

        return $found === null || ($found['reversed'] ?? false) === true ? null : (string) $found['id'];
    }

    private function takeBack(Withdrawal $one): void
    {
        if (($this->stripe->get("transfers/{$one->transfer_id}")['reversed'] ?? false) !== true) {
            $this->firmly($one, 'back', "transfers/{$one->transfer_id}/reversals", ['amount' => $one->net]);
        }
    }

    private function open(Profile $profile, User $user): string
    {
        $isAustralian = ($this->stripe->get('account')['country'] ?? 'AU') === 'AU';

        if (! $isAustralian && $this->stripe->isLive()) {
            throw new Refused('Real money needs an Australian Stripe account.');
        }

        $with = [
            'type' => 'express', 'country' => 'AU', 'email' => $user->email, 'business_type' => $profile->kind === 'person' ? 'individual' : 'company',
            // We start each payout ourselves, so one withdrawal is one payment at their bank.
            'settings' => ['payouts' => ['schedule' => ['interval' => 'manual']]], 'metadata' => ['member' => (string) $user->id],
        ];
        // What the member told us already, so Stripe asks less. The identity and the bank account stay between them and Stripe.
        $known = self::known($profile, $user);
        // An account in Australia takes transfers in one of two ways: as a recipient only, or together with card payments, which nobody uses here.
        $recipient = [...$with, 'capabilities' => ['transfers' => ['requested' => 'true']], 'tos_acceptance' => ['service_agreement' => 'recipient']];
        $full = [...$with, 'capabilities' => ['card_payments' => ['requested' => 'true'], 'transfers' => ['requested' => 'true']]];
        $once = "member-{$profile->id}-".now()->getTimestamp();

        try {
            return (string) $this->stripe->post('accounts', [...($isAustralian ? $full : $recipient), ...$known], "{$once}-k")['id'];
        } catch (Refused $no) {
            // A phone or a postcode that Stripe does not like must never stop anyone: then Stripe asks it itself.
            report($no);
        }

        try {
            return (string) $this->stripe->post('accounts', $isAustralian ? $full : $recipient, "{$once}-a")['id'];
        } catch (Refused $first) {
            // Which of the two fits depends on the countries, and Stripe says it only by trying.
            try {
                return (string) $this->stripe->post('accounts', $isAustralian ? $recipient : $full, "{$once}-b")['id'];
            } catch (Refused $second) {
                // Both answers, so HQ sees the real reason and not only the last one.
                throw new Refused(mb_substr($first->getMessage(), 0, 115).' | '.mb_substr($second->getMessage(), 0, 115), 'accounts');
            }
        }
    }

    /** @return array<string, mixed> */
    private static function known(Profile $profile, User $user): array
    {
        $address = ['line1' => $profile->address['street'], 'city' => $profile->address['suburb'], 'state' => $profile->address['state'], 'postal_code' => $profile->address['postcode'], 'country' => 'AU'];
        $words = preg_split('/\s+/', trim($profile->name)) ?: [];
        $last = count($words) > 1 ? (string) array_pop($words) : '';
        $shop = ['business_profile' => ['mcc' => '7311', 'product_description' => 'Shares homes for sale or rent on Social Real Estate, and gets a reward.']];

        return $profile->kind === 'person'
            ? [...$shop, 'individual' => array_filter(['first_name' => implode(' ', $words), 'last_name' => $last, 'email' => $user->email, 'address' => $address])]
            : [...$shop, 'company' => array_filter(['name' => $profile->name, 'tax_id' => $profile->abn, 'address' => $address])];
    }

    /** @param array<string, mixed> $account */
    private static function isReady(array $account): bool
    {
        return ($account['payouts_enabled'] ?? false) === true && ($account['capabilities']['transfers'] ?? '') === 'active';
    }
}
