<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Modules\Ledger\Contracts\MoreComing;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The parts of subscriptions that wait some days, so a member sees them from the day of the payment. */
final readonly class ComingShares implements MoreComing
{
    public function __construct(private Features $features, private SubscriptionReasons $reasons) {}

    public function for(int $userId): array
    {
        if (! $this->features->enabled('module.subscriptions') || ! $this->features->enabled('subscriptions.pay')) {
            return [];
        }

        $rows = DB::table('subscription_parts')->join('subscription_payments', 'subscription_payments.id', '=', 'subscription_payment_id')->where('user_id', $userId)->where('cents', '>', 0)->where('ready_at', '>', now())
            ->orderBy('ready_at')->orderBy('level')->limit(50)->get(['subscription_payments.id', 'level', 'cents', 'ready_at']);
        $why = $this->reasons->reasons($userId, array_values($rows->map(fn (stdClass $one): string => "subscription:{$one->id}")->unique()->all()));

        return array_values($rows->map(fn (stdClass $one): array => [
            'title' => (int) $one->level === 1 ? 'Somebody you invited paid a subscription' : 'Somebody in your network paid a subscription',
            'about' => collect($why["subscription:{$one->id}"] ?? [])->firstWhere('level', (int) $one->level)?->words() ?? '', 'cents' => (int) $one->cents, 'on' => CarbonImmutable::parse((string) $one->ready_at)->toIso8601String(), 'isHeld' => false,
        ])->all());
    }
}
