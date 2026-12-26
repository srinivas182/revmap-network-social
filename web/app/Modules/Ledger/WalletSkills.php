<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;

/** "How much did I earn?" Only their own wallet, and only numbers that are in the books. */
final readonly class WalletSkills implements ProvidesSkills
{
    public function __construct(private Books $books, private Features $features) {}

    public function skills(Asker $asker): array
    {
        return $asker->user !== null && $asker->role?->role !== Role::Admin && $this->features->enabled('wallet.on', $asker->user) ? [new Skill('money.look', 'Show what they earned and what is in their wallet. "How much did I earn?"', [], false)] : [];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        return $this->skills($asker) !== [] && preg_match('/\b((how much|what) (did|have|do) i (earn|earned|make|made)|how much (do i have|have i got)|my (wallet|earnings|rewards|balance|money)|when .*\b(paid|payout))\b/i', $words) === 1 && preg_match('/\bhow (do|can) i\b/i', $words) === 0 ? new Wish('money.look') : null;
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $user = $asker->user ?? throw new NotClear('Please sign in first.');
        $sums = $this->books->of($user->id);
        $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);

        return new Found('You can take out '.$money($sums['ready']).' now.', 90, points: ['Earned in total: '.$money($this->books->earned($user->id)), 'Still pending: '.$money($sums['pending'] + $sums['check']), 'On its way to your bank: '.$money($sums['leaving']), 'Paid out: '.$money($sums['paid'])], steps: [['kind' => 'link', 'label' => 'Open my wallet', 'href' => '/wallet']]);
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        throw new NotClear('I can only show this.');
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        throw new NotClear('I can only show this.');
    }
}
