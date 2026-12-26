<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;

/** What a member hears. Changes of a bank account and money that left always go by email: nobody can switch those off. */
final readonly class News
{
    public function __construct(private Messenger $messenger, private Notifier $notifier) {}

    public function arrived(Withdrawal $one): void
    {
        $money = Cashier::money($one->net);
        $this->tell($one, 'paid', "{$money} is in your bank", ["We paid {$money} to your account ending in ".mb_substr($one->to['number'], -3).'.', ...($one->held > 0 ? [Cashier::money($one->held).' was held back for the tax office, because we have no ABN from you.'] : []), 'Your paper for the tax office is ready to download.'], 'See your payment');
    }

    public function failed(Withdrawal $one): void
    {
        $this->tell($one, 'failed', 'Your payment came back', ['We could not pay '.Cashier::money($one->net).' to your bank. The money is in your wallet again, and nothing is lost.', (string) $one->reason], 'Look at your details');
    }

    public function profile(Profile $profile, bool $isNewBank): void
    {
        $isNewBank && $this->messenger->email($profile->user->email, new Letter('Your bank account was changed', 'Your bank account was changed', $profile->user->firstName(), ["Your money from Social Real Estate now goes to the account ending in {$profile->bank_end}."], button: 'See your details', link: url('/payout/details'), note: 'If you did not do this, sign in now, change how you sign in, and tell SRE. Nothing is paid to a new account in the first days.', key: 'money.bank'));
    }

    public function decided(Profile $profile): void
    {
        $ok = $profile->status === 'ok';
        $title = $ok ? 'Your details are right' : 'Please look at your details again';
        $this->notifier->tell($profile->user, new Alert(AlertKind::Reward, "tax.{$profile->id}.".$profile->updated_at->getTimestamp(), $title, $ok ? 'You can move your money to your bank.' : $profile->reason, $ok ? '/payout' : '/payout/details', new Letter($title, $title, $profile->user->firstName(), [$ok ? 'You can move your money to your bank now.' : (string) $profile->reason], button: $ok ? 'Move money' : 'Change your details', link: url($ok ? '/payout' : '/payout/details'), key: 'money.details')));
    }

    /** @param list<string> $lines */
    private function tell(Withdrawal $one, string $what, string $title, array $lines, string $button): void
    {
        $user = User::query()->find($one->user_id);

        if ($user === null || $user->closes_at !== null) {
            return;
        }

        $this->notifier->tell($user, new Alert(AlertKind::Reward, "payout.{$one->id}.{$what}", $title, $lines[0], '/payout', isEmailed: true));
        $this->messenger->email($user->email, new Letter($title, $title, $user->firstName(), $lines, button: $button, link: url($what === 'failed' ? '/payout/details' : '/payout'), key: 'money.payout'));
    }
}
