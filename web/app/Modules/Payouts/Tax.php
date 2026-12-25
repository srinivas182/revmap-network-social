<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;

/** What is held back, what GST there is, and which paper goes with it. The values are settings, because the accountant decides them. */
final readonly class Tax
{
    public function __construct(private Settings $settings) {}

    /** @return array{gst: int, onTop: bool, held: int, net: int, paper: string, why: string} */
    public function of(Profile $profile, int $gross): array
    {
        $gst = $this->gst($profile, $gross);
        $onTop = $gst > 0 && $this->settings->get('payouts.gst-on-top') === true;
        $held = $this->mustHold($profile, $gross) ? intdiv($gross * (int) $this->settings->get('payouts.hold-back'), 100) : 0;

        return ['gst' => $gst, 'onTop' => $onTop, 'held' => $held, 'net' => $gross - $held + ($onTop ? $gst : 0), 'paper' => $gst > 0 ? 'invoice' : 'note', 'why' => match (true) {
            $held > 0 => "You have no ABN, so we must send {$this->settings->get('payouts.hold-back')}% to the tax office.",
            $gst > 0 => $onTop ? 'You are registered for GST, so we pay the GST on top. You pay it to the tax office.' : 'You are registered for GST. It is inside this amount, and you pay it to the tax office.',
            $profile->abn !== null => 'Nothing is held back, because we have your ABN.',
            $profile->statement === 'hobby' => 'Nothing is held back, because you told us that this is a hobby or private.',
            default => "Nothing is held back yet, because it is \${$this->settings->get('payouts.hold-over')} or less this tax year.",
        }];
    }

    /** SRE can only make a tax invoice for someone when both are registered for GST. */
    private function gst(Profile $profile, int $gross): int
    {
        if (! $profile->gst || $profile->abn === null || $this->settings->get('billing.gst') !== true) {
            return 0;
        }

        $rate = (int) $this->settings->get('payouts.gst-rate');

        return $this->settings->get('payouts.gst-on-top') === true ? (int) round($gross * $rate / 100) : (int) round($gross * $rate / (100 + $rate));
    }

    /** Many small payments count together, so splitting one amount changes nothing. */
    private function mustHold(Profile $profile, int $gross): bool
    {
        if ($profile->abn !== null || $profile->statement !== null) {
            return false;
        }

        $before = (int) Withdrawal::query()->where('user_id', $profile->user_id)->whereNotIn('status', ['cancelled', 'failed'])->where('created_at', '>=', self::yearStart())->sum('gross');

        return $before + $gross > (int) $this->settings->get('payouts.hold-over') * 100;
    }

    /** The Australian tax year starts on 1 July. */
    public static function yearStart(?int $year = null): CarbonImmutable
    {
        $now = CarbonImmutable::now('Australia/Melbourne');

        return CarbonImmutable::parse(($year ?? ($now->month >= 7 ? $now->year : $now->year - 1)).'-07-01', 'Australia/Melbourne')->utc();
    }
}
