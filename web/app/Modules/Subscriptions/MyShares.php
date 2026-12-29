<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Modules\Subscriptions\Contracts\SubscriptionShares;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class MyShares implements SubscriptionShares
{
    public function __construct(private Shares $shares, private Features $features) {}

    public function of(int $userId): array
    {
        $isOn = $this->features->enabled('module.subscriptions') && $this->features->enabled('subscriptions.pay');
        $mine = fn () => DB::table('subscription_parts as part')->join('subscription_payments as payment', 'payment.id', '=', 'part.subscription_payment_id')->where('part.user_id', $userId)->where('part.cents', '>', 0);
        $rows = ! $isOn ? collect() : $mine()->join('subscriptions', 'subscriptions.id', '=', 'payment.subscription_id')->orderByDesc('part.id')->limit(50)->get(['part.id', 'part.level', 'part.share', 'part.cents', 'payment.paid_at', 'payment.ready_at', 'subscriptions.user_id']);

        return [
            'on' => $isOn, 'levels' => array_values(array_map(self::percent(...), $this->shares->levels())),
            'ready' => $isOn ? (int) $mine()->where('payment.ready_at', '<=', now())->sum('part.cents') : 0, 'coming' => $isOn ? (int) $mine()->where('payment.ready_at', '>', now())->sum('part.cents') : 0,
            'payments' => array_values($rows->map(fn (stdClass $one): array => ['id' => (int) $one->id, 'person' => (int) $one->user_id, 'level' => (int) $one->level, 'share' => self::percent((int) $one->share), 'cents' => (int) $one->cents, 'at' => (string) $one->paid_at, 'readyAt' => (string) $one->ready_at, 'isReady' => now()->gte((string) $one->ready_at)])->all()),
        ];
    }

    private static function percent(int $share): string
    {
        return rtrim(rtrim(number_format($share / 100, 2), '0'), '.').'%';
    }
}
