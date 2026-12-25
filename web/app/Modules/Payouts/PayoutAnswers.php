<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Str;

/** "When do I get my money?" and "Why is tax taken?", for the person who asks. */
final readonly class PayoutAnswers implements ProvidesAnswers
{
    public function __construct(private Features $features, private Settings $settings) {}

    public function about(): string
    {
        return 'money';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        $text = Str::lower($question);

        if ($asker->user === null || ! $this->features->enabled('module.payouts', $asker->user)) {
            return null;
        }

        if (preg_match('/\b(tax|abn|gst|withh\w+|held back)\b.*\b(reward|wallet|payment|money|earn\w*|why|need)|\b(why|need)\b.*\b(abn|tax (is|was|held))/', $text) === 1) {
            return new Found("With an ABN, nothing is held back. Sharing as a hobby or in private: you sign that once, and nothing is held back. With neither, we must send {$this->settings->get('payouts.hold-back')}% to the tax office above \${$this->settings->get('payouts.hold-over')}. This is general information. An accountant can tell you what is right for you.", 72, steps: [['kind' => 'link', 'label' => 'My tax details', 'href' => '/payout/details']]);
        }

        if (preg_match('/\b(withdraw|pay ?out|cash out|(move|send|get|transfer) (my |the )?(money|rewards?|wallet)\b|when .*(my money|be paid|get paid)|to my bank)/', $text) !== 1) {
            return null;
        }

        $last = Withdrawal::query()->where('user_id', $asker->user->id)->latest('id')->first();
        $now = $last === null ? 'Choose an amount, and see first what the bank gets after tax. ' : Cashier::money($last->net)." ({$last->number()}): {$last->label()}. ";

        return new Found($now.'Two people at SRE look at each payment, and a new bank account waits '.$this->settings->get('payouts.bank-days').' days, to keep your money safe.', 72, steps: [['kind' => 'link', 'label' => 'Move money to my bank', 'href' => '/payout']]);
    }
}
