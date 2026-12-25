<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;

/** For SRE: payments that are not like the others. It stops nothing; a person looks. */
final readonly class PayoutsHelp implements ProvidesHelp
{
    public function __construct(private Settings $settings) {}

    public function signs(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Admin || ! $role->can(StaffArea::Money)) {
            return [];
        }

        $times = (int) $this->settings->get('payouts.odd-times');
        $first = (int) $this->settings->get('payouts.odd-first') * 100;
        $asked = Withdrawal::query()->with('user:id,name')->where('status', 'asked')->orderBy('id')->limit(500)->get();
        $usual = Withdrawal::query()->toBase()->where('status', 'paid')->whereIn('user_id', $asked->pluck('user_id'))->selectRaw('user_id, percentile_cont(0.5) within group (order by net) as usual, count(*) as total')->groupBy('user_id')->get()->keyBy('user_id');
        $profiles = Profile::query()->whereIn('user_id', $asked->pluck('user_id'))->get(['id', 'user_id', 'bank_at'])->keyBy('user_id');
        $shared = Profile::query()->toBase()->whereIn('bank_mark', $asked->pluck('bank_mark')->unique())->selectRaw('bank_mark, count(*) as total')->groupBy('bank_mark')->havingRaw('count(*) > 1')->pluck('total', 'bank_mark');
        $signs = [];

        foreach ($asked as $one) {
            $name = $one->user->name ?? 'A member';
            $before = $usual->get($one->user_id);
            $profile = $profiles->get($one->user_id);
            $href = $profile === null ? '/admin/payouts' : "/admin/payouts/people/{$profile->id}";
            $asks = ['Asks for', Cashier::money($one->net)];

            if (isset($shared[$one->bank_mark])) {
                $signs[] = new Sign("payout.{$one->id}.shared", "{$name} uses the same bank account as someone else", 'It can be a couple, or one person with two accounts. Look before you pay.', [$asks, ['Members with this account', (string) $shared[$one->bank_mark]]], $href, 'Look at it', 'bad', 1);
            } elseif ($before !== null && (int) $before->total >= 2 && $one->net >= $times * (float) $before->usual) {
                $signs[] = new Sign("payout.{$one->id}.more", "{$name} asks for much more than usual", 'Look at the rewards behind it before you pay.', [$asks, ['Usual payment', Cashier::money((int) $before->usual)], ['Paid before', "{$before->total} times"]], $href, 'Look at it', 'warn', 1);
            } elseif ($before === null && $one->net >= $first) {
                $signs[] = new Sign("payout.{$one->id}.first", "The first payment of {$name} is large", 'A first payment is the one to look at twice.', [$asks, ['Paid before', 'Never'], ...($profile === null ? [] : [['Bank account since', $profile->bank_at->setTimezone('Australia/Melbourne')->format('j M Y')]])], $href, 'Look at it', 'warn', 2);
            }
        }

        // Many small ones in one day can be one person with many accounts.
        $day = $asked->filter(fn (Withdrawal $one): bool => $one->created_at->gt(now()->subDay()))->count();
        $normal = (int) ceil(Withdrawal::query()->whereBetween('created_at', [now()->subDays(29), now()->subDay()])->count() / 28);
        $day >= 10 && $day >= 3 * max(1, $normal) && $signs[] = new Sign('payout.rush.'.today()->toDateString(), 'Many people asked for money today', 'Look if they share a link, a group or an address.', [['Last 24 hours', (string) $day], ['A usual day', (string) $normal]], '/admin/payouts', 'See the list', 'warn', 1);

        return $signs;
    }

    public function topics(User $user, RoleContext $role): array
    {
        return [];
    }
}
