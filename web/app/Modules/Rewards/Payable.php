<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Rewards\Contracts\MayEarn;
use App\Platform\Features\Features;

/** Only a rule that runs can pay. So a post is marked only when it can really bring money to the person who shares it. */
final readonly class Payable implements MayEarn
{
    public function __construct(private Features $features) {}

    public function by(?string $path): bool
    {
        if (! $this->features->enabled('rewards.on', auth()->user())) {
            return false;
        }

        // A home pays whoever shared it. An agent or a seller pays, so whoever brought them may earn.
        // The others pay nothing themselves: they bring money only through the people they bring.
        $who = match (true) {
            $path === null => [Who::Sharer, Who::Introducer],
            str_starts_with($path, '/property/') => [Who::Sharer, Who::Introducer],
            in_array($path, ['/for/buyers', '/for/community', '/for/socialisers'], true) => [Who::Second],
            in_array($path, ['/for/agents', '/for/sellers'], true) => [Who::Introducer],
            default => [Who::Sharer, Who::Introducer],
        };

        return RewardRule::query()->where('status', 'live')->get()->contains(fn (RewardRule $rule): bool => array_filter($who, fn (Who $one): bool => $rule->read()->has($one)) !== []);
    }
}
