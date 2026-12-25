<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Helper\Made;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Helper\Topic;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

/** Explains what someone earned, from their own rewards. It never says what they will earn. */
final readonly class RewardsHelp implements ProvidesHelp
{
    public function __construct(private Features $features) {}

    public function signs(User $user, RoleContext $role): array
    {
        if ($role->role === Role::Admin || ! $this->features->enabled('rewards.on', $user)) {
            return [];
        }

        return array_values(Reward::query()->with('source')->where(['user_id' => $user->id, 'status' => 'cancelled'])->orderByDesc('id')->limit(10)->get()->filter(fn (Reward $one): bool => $one->mayAsk())->take(2)->map(fn (Reward $one): Sign => new Sign("reward.{$one->id}.no", 'A reward was not given', 'You can ask us once to look again, within 30 days.', [['Reward', self::money($one->amount)], ['Why', (string) ($one->reason ?? 'See the page')]], '/rewards', 'Read why', 'warn', 3))->all());
    }

    public function topics(User $user, RoleContext $role): array
    {
        return in_array($role->role, [Role::Socialiser, Role::Community], true) && $this->features->enabled('rewards.on', $user) ? [new Topic('reward.explain', 'Explain my rewards', 'What is ready, what waits and why', fn (): Made => $this->explain($user))] : [];
    }

    private function explain(User $user): Made
    {
        $all = Reward::query()->with('source')->where('user_id', $user->id)->orderByDesc('id')->limit(200)->get();
        $sum = fn (string $status): int => (int) $all->where('status', $status)->sum(fn (Reward $one): int => $one->left());
        $links = [['label' => 'See each reward', 'href' => '/rewards']];
        $always = 'A reward comes only when a customer who came through your link pays, and only after the days in which the money can still go back. So nobody can say before what you get.';

        if ($all->isEmpty()) {
            return new Made("You have no reward yet.\n\n{$always}", links: $links);
        }

        $lines = [$sum('ready') > 0 ? self::money($sum('ready')).' is ready. It is in your wallet.' : 'Nothing is ready now.'];

        foreach ($all->where('status', 'waiting')->sortBy('ready_on')->take(3) as $one) {
            $lines[] = self::money($one->left())." for {$one->source->about} waits".($one->ready_on === null ? ', because the payment is not final yet.' : " until {$one->ready_on->setTimezone('Australia/Melbourne')->format('j F')}. Until then the customer can still get the money back.");
        }

        $sum('check') > 0 && $lines[] = self::money($sum('check')).' is being checked by a person at SRE. That happens when something looks unusual. You hear from us.';
        $back = (int) $all->sum('back');
        $back > 0 && $lines[] = self::money($back).' went back, because a customer got money back.';

        return new Made(implode("\n", $lines)."\n\n{$always}", 'Explain these rewards to the member in at most three short paragraphs: what is ready, what waits and why, and what went back. Keep every sum and date exactly. Never say or hint what the member gets in the future.', words: 130, never: Made::NO_EARNINGS, links: $links);
    }

    private static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
